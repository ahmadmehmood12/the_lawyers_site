<?php

namespace App\Models;

use App\Models\Concerns\HasLegalWorkflow;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/**
 * A configurable calculator rule (court fee, property transfer charge, land measurement standard,
 * limitation period, notice period). Rates and amounts live in `config` and are maintained by the
 * platform admin with a jurisdiction, effective dates and a source — never in application code.
 * `code` groups the versions of one rule across amendments (one row per effective period).
 */
#[Fillable(['kind', 'jurisdiction', 'code', 'name', 'name_ur', 'category', 'court_type', 'config', 'legal_provision', 'schedule_reference', 'source_reference', 'source_url', 'notes', 'notes_ur', 'effective_from', 'effective_to', 'review_due_on', 'status', 'sort_order', 'created_by', 'updated_by', 'reviewed_by', 'reviewed_at', 'published_by', 'published_at'])]
class LegalRule extends Model
{
    use HasLegalWorkflow;

    public const KINDS = ['court_fee', 'property_transfer', 'land_standard', 'limitation', 'notice_period'];

    public const JURISDICTIONS = ['federal', 'punjab', 'sindh', 'kp', 'balochistan', 'ict'];

    protected function casts(): array
    {
        return ['config' => 'array', 'effective_from' => 'date', 'effective_to' => 'date', 'sort_order' => 'integer'];
    }

    /** In force on the given day (open-ended dates count as in force). */
    #[Scope]
    protected function effectiveOn(Builder $query, CarbonInterface $date): void
    {
        $day = $date->toDateString();
        $query->where(fn ($q) => $q->whereNull('effective_from')->orWhereDate('effective_from', '<=', $day))
            ->where(fn ($q) => $q->whereNull('effective_to')->orWhereDate('effective_to', '>=', $day));
    }

    /**
     * What a calculator shows about the rule it applied.
     *
     * @return array{id: int, code: string, name: string, jurisdiction: string, jurisdiction_label: string, provision: ?string, schedule: ?string, source: ?string, source_url: ?string, effective_from: ?string, effective_to: ?string, notes: ?string, reviewed_at: ?string, outdated: bool}
     */
    public function toCalculator(): array
    {
        return [
            'id' => $this->id,
            'code' => $this->code,
            'name' => $this->localized('name') ?? $this->name,
            'jurisdiction' => $this->jurisdiction,
            'jurisdiction_label' => self::jurisdictionLabel($this->jurisdiction),
            'provision' => $this->legal_provision,
            'schedule' => $this->schedule_reference,
            'source' => $this->source_reference,
            'source_url' => $this->source_url,
            'effective_from' => $this->effective_from?->toDateString(),
            'effective_to' => $this->effective_to?->toDateString(),
            'notes' => $this->localized('notes'),
            'reviewed_at' => $this->reviewed_at?->toDateString(),
            'outdated' => $this->isOutdated(),
        ];
    }

    public static function jurisdictionLabel(?string $jurisdiction): string
    {
        return match ($jurisdiction) {
            'punjab' => __('Punjab'),
            'sindh' => __('Sindh'),
            'kp' => __('Khyber Pakhtunkhwa'),
            'balochistan' => __('Balochistan'),
            'ict' => __('Islamabad Capital Territory'),
            default => __('Federal (all Pakistan)'),
        };
    }

    /** @return list<array{value: string, label: string}> */
    public static function jurisdictionOptions(bool $withFederal = true): array
    {
        return array_values(array_map(fn (string $j) => ['value' => $j, 'label' => self::jurisdictionLabel($j)], array_filter(self::JURISDICTIONS, fn ($j) => $withFederal || $j !== 'federal')));
    }
}
