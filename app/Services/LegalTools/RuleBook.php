<?php

namespace App\Services\LegalTools;

use App\Models\LegalRule;
use Carbon\CarbonInterface;
use Illuminate\Support\Collection;

/**
 * Reads the admin-maintained calculator rules. Only PUBLISHED rules in force on the given day are
 * ever used by a calculator; drafts and rules under review never reach a result.
 */
class RuleBook
{
    /** @return Collection<int, LegalRule> */
    public function rules(string $kind, ?string $jurisdiction = null, ?CarbonInterface $on = null): Collection
    {
        return LegalRule::query()->published()->where('kind', $kind)
            ->when($jurisdiction, fn ($q) => $q->whereIn('jurisdiction', [$jurisdiction, 'federal']))
            ->effectiveOn($on ?? today())
            ->orderBy('sort_order')->orderBy('name')->get();
    }

    public function find(string $kind, mixed $id, ?CarbonInterface $on = null): ?LegalRule
    {
        if (! is_numeric($id)) {
            return null;
        }

        return LegalRule::query()->published()->where('kind', $kind)->effectiveOn($on ?? today())->find((int) $id);
    }

    /**
     * Select options for a rule picker; `meta` lets the form filter them by other fields.
     *
     * @return list<array{value: int, label: string, meta: array<string, mixed>}>
     */
    public function options(string $kind, ?CarbonInterface $on = null): array
    {
        return $this->rules($kind, null, $on)->map(fn (LegalRule $r) => [
            'value' => $r->id,
            'label' => $r->localized('name') ?? $r->name,
            'meta' => ['jurisdiction' => $r->jurisdiction, 'category' => $r->category, 'court_type' => $r->court_type, 'provision' => $r->legal_provision, 'effective_from' => $r->effective_from?->toDateString()],
        ])->values()->all();
    }
}
