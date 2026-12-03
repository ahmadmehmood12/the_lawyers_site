<?php

namespace App\Services\LegalTools;

use App\Enums\LegalContentStatus;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Publishing workflow for Legal Tools content and rules: editors (legal_content.manage) write and
 * submit; reviewers (legal_content.publish) approve and publish, return to draft or archive. Every
 * create, edit and status change is kept in legal_revisions with the user, the changed fields and a
 * note (amendment history). An editor's change to published content sends it back for review.
 */
class ContentWorkflow
{
    /** Allowed transitions: from → [to => permission]. */
    private const TRANSITIONS = [
        'draft' => ['under_review' => 'legal_content.manage', 'published' => 'legal_content.publish', 'archived' => 'legal_content.publish'],
        'under_review' => ['published' => 'legal_content.publish', 'draft' => 'legal_content.publish', 'archived' => 'legal_content.publish'],
        'published' => ['under_review' => 'legal_content.publish', 'archived' => 'legal_content.publish'],
        'archived' => ['draft' => 'legal_content.manage'],
    ];

    public static function canPublish(User $user): bool
    {
        return $user->can('legal_content.publish');
    }

    /** @param  array<string, mixed>  $attributes */
    public function create(string $modelClass, array $attributes, User $user, ?string $note = null): Model
    {
        return DB::transaction(function () use ($modelClass, $attributes, $user, $note) {
            /** @var Model $item */
            $item = new $modelClass;
            $item->fill($attributes + ['status' => LegalContentStatus::Draft->value, 'created_by' => $user->id, 'updated_by' => $user->id]);
            $item->save();
            $this->log($item, 'created', null, $item->status->value, null, $user, $note);

            return $item;
        });
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    public function update(Model $item, array $attributes, User $user, ?string $note = null): Model
    {
        return DB::transaction(function () use ($item, $attributes, $user, $note) {
            $item->fill($attributes + ['updated_by' => $user->id]);
            $changes = [];
            foreach ($item->getDirty() as $field => $new) {
                if (in_array($field, ['updated_by', 'updated_at'], true)) {
                    continue;
                }
                $changes[$field] = ['from' => $item->getOriginal($field), 'to' => $item->getAttribute($field)];
            }
            $from = $item->status->value;
            if ($changes && $from === LegalContentStatus::Published->value && ! self::canPublish($user)) {
                $item->status = LegalContentStatus::UnderReview;
            }
            $item->save();
            if ($changes) {
                $this->log($item, 'updated', $from, $item->status->value, $this->compact($changes), $user, $note);
            }

            return $item;
        });
    }

    public function transition(Model $item, LegalContentStatus $to, User $user, ?string $note = null): Model
    {
        $from = $item->status->value;
        $permission = self::TRANSITIONS[$from][$to->value] ?? null;
        if ($permission === null) {
            throw ValidationException::withMessages(['status' => __('An item that is :from cannot be moved to :to.', ['from' => $item->status->label(), 'to' => $to->label()])]);
        }
        if (! $user->can($permission)) {
            throw new AuthorizationException(__('Only a legal reviewer can make this change.'));
        }
        if ($to === LegalContentStatus::Draft && $from === LegalContentStatus::UnderReview->value && blank($note)) {
            throw ValidationException::withMessages(['note' => __('Say what needs to change when returning an item to draft.')]);
        }

        return DB::transaction(function () use ($item, $to, $user, $note, $from) {
            $item->status = $to;
            $item->updated_by = $user->id;
            if ($to === LegalContentStatus::Published) {
                $item->reviewed_by = $user->id;
                $item->reviewed_at = now();
                $item->published_by = $user->id;
                $item->published_at = now();
            }
            $item->save();
            $this->log($item, match ($to) {
                LegalContentStatus::UnderReview => 'submitted',
                LegalContentStatus::Published => 'published',
                LegalContentStatus::Archived => 'archived',
                LegalContentStatus::Draft => $from === 'archived' ? 'restored' : 'returned',
            }, $from, $to->value, null, $user, $note);

            return $item;
        });
    }

    public function delete(Model $item, User $user): void
    {
        $this->log($item, 'deleted', $item->status->value, null, null, $user, null);
        $item->delete();
    }

    /** @param  array<string, array{from: mixed, to: mixed}>|null  $changes */
    private function log(Model $item, string $action, ?string $from, ?string $to, ?array $changes, User $user, ?string $note): void
    {
        $item->revisions()->create([
            'action' => $action, 'status_from' => $from, 'status_to' => $to,
            'changes' => $changes, 'note' => $note ? mb_substr($note, 0, 1000) : null, 'user_id' => $user->id, 'created_at' => now(),
        ]);
    }

    /**
     * Keeps long text diffs readable in the history (first 300 characters).
     *
     * @param  array<string, array{from: mixed, to: mixed}>  $changes
     * @return array<string, array{from: mixed, to: mixed}>
     */
    private function compact(array $changes): array
    {
        $short = fn ($v) => is_string($v) && mb_strlen($v) > 300 ? mb_substr($v, 0, 300).'…' : ($v instanceof \BackedEnum ? $v->value : ($v instanceof \DateTimeInterface ? $v->format('Y-m-d') : $v));

        return array_map(fn ($c) => ['from' => $short($c['from']), 'to' => $short($c['to'])], $changes);
    }
}
