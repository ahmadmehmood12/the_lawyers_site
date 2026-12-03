<?php

namespace App\Services\LegalTools;

use App\Models\LegalToolVisit;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * Per-user "recently used" and "frequently used" tools, and recently viewed terms, sections and
 * guides (legal_tool_visits). One row per user + item; never shared with other users.
 */
class UsageTracker
{
    public function record(User $user, string $kind, string $key): void
    {
        DB::table('legal_tool_visits')->upsert(
            [['user_id' => $user->id, 'kind' => $kind, 'key' => mb_substr($key, 0, 160), 'hits' => 1, 'last_visited_at' => now()]],
            ['user_id', 'kind', 'key'],
            ['hits' => DB::raw('hits + 1'), 'last_visited_at' => now()],
        );
    }

    /** @return list<string> */
    public function recent(User $user, string $kind, int $limit = 6): array
    {
        return LegalToolVisit::query()->where('user_id', $user->id)->where('kind', $kind)
            ->orderByDesc('last_visited_at')->limit($limit)->pluck('key')->all();
    }

    /** @return list<string> */
    public function frequent(User $user, string $kind, int $limit = 6): array
    {
        return LegalToolVisit::query()->where('user_id', $user->id)->where('kind', $kind)
            ->orderByDesc('hits')->orderByDesc('last_visited_at')->limit($limit)->pluck('key')->all();
    }
}
