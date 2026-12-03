<?php

namespace App\Http\Controllers\Workspace\LegalTools;

use App\Http\Controllers\Controller;
use App\Models\LegalAct;
use App\Models\LegalGuide;
use App\Models\LegalSection;
use App\Models\LegalTerm;
use App\Models\SavedCalculation;
use App\Services\LegalTools\ToolRegistry;
use App\Services\LegalTools\UsageTracker;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Legal dictionary, statute library and practice guides (docs/Modules/Legal-Tools.md#resources).
 * Only PUBLISHED content is shown; every page carries its "last reviewed" date and an outdated flag.
 */
class LegalLibraryController extends Controller
{
    public function __construct(private UsageTracker $usage) {}

    public function dictionary(Request $request): Response
    {
        $this->authorize('useTools', SavedCalculation::class);
        $filters = $request->validate([
            'q' => ['nullable', 'string', 'max:100'],
            'category' => ['nullable', Rule::in(LegalTerm::CATEGORIES)],
            'letter' => ['nullable', 'string', 'size:1', 'alpha'],
        ]);
        $like = isset($filters['q']) ? '%'.$this->escape($filters['q']).'%' : null;

        $terms = LegalTerm::query()->published()
            ->when($like, fn ($q) => $q->where(fn ($w) => $w->where('term', 'like', $like)->orWhere('term_ur', 'like', $like)->orWhere('summary', 'like', $like)->orWhere('summary_ur', 'like', $like)))
            ->when($filters['category'] ?? null, fn ($q, $c) => $q->where('category', $c))
            ->when($filters['letter'] ?? null, fn ($q, $l) => $q->where('term', 'like', strtoupper($l).'%'))
            ->orderBy('term')->paginate(30)->withQueryString()->through(fn (LegalTerm $t) => $t->toListItem());

        return Inertia::render('Workspace/LegalTools/Dictionary', [
            'terms' => $terms,
            'filters' => ['q' => $filters['q'] ?? null, 'category' => $filters['category'] ?? null, 'letter' => $filters['letter'] ?? null],
            'categories' => array_map(fn ($c) => ['value' => $c, 'label' => LegalTerm::categoryLabel($c)], LegalTerm::CATEGORIES),
            'letters' => LegalTerm::query()->published()->selectRaw('UPPER(LEFT(term, 1)) as l')->distinct()->orderBy('l')->pluck('l'),
        ]);
    }

    public function term(Request $request, LegalTerm $term): Response
    {
        $this->authorize('useTools', SavedCalculation::class);
        abort_unless($term->status->value === 'published', 404);
        $this->usage->record($request->user(), 'term', $term->slug);
        $related = LegalTerm::query()->published()->whereIn('slug', $term->related_terms ?? [])->get()->map->toListItem();

        return Inertia::render('Workspace/LegalTools/Term', [
            'term' => $term->toListItem() + [
                'definition' => $term->definition,
                'definition_ur' => $term->definition_ur,
                'provision' => $term->provision,
                'example' => $term->example,
                'example_ur' => $term->example_ur,
                'related_topics' => $term->related_topics ?? [],
                'source_reference' => $term->source_reference,
                'reviewed_at' => ($term->reviewed_at ?? $term->published_at)?->toDateString(),
                'outdated' => $term->isOutdated(),
            ],
            'related' => $related,
            'guides' => LegalGuide::query()->published()->whereIn('slug', $term->related_topics ?? [])->get()
                ->map(fn (LegalGuide $g) => ['slug' => $g->slug, 'title' => $g->localized('title'), 'icon' => $g->icon]),
            'tools' => collect(app(ToolRegistry::class)->summaries())->whereIn('guide', $term->related_topics ?? [])->values(),
        ]);
    }

    public function library(Request $request): Response
    {
        $this->authorize('useTools', SavedCalculation::class);
        $filters = $request->validate([
            'q' => ['nullable', 'string', 'max:100'],
            'category' => ['nullable', 'string', 'max:40'],
            'act' => ['nullable', 'string', 'max:160'],
        ]);
        $q = trim((string) ($filters['q'] ?? ''));

        $sections = null;
        if ($q !== '' || ! empty($filters['act'])) {
            $like = '%'.$this->escape($q).'%';
            $number = preg_replace('/^(s(ec(tion)?)?|art(icle)?)\.?\s*/i', '', $q);
            $sections = $this->publishedSections()->with('act')
                ->when(! empty($filters['act']), fn ($w) => $w->whereHas('act', fn ($a) => $a->where('slug', $filters['act'])))
                ->when(! empty($filters['category']), fn ($w) => $w->whereHas('act', fn ($a) => $a->where('category', $filters['category'])))
                ->when($q !== '', fn ($w) => $w->where(fn ($s) => $s->where('number', $number)->orWhere('number', 'like', $this->escape($number).'%')
                    ->orWhere('heading', 'like', $like)->orWhere('heading_ur', 'like', $like)->orWhere('keywords', 'like', $like)->orWhere('explanation', 'like', $like)
                    ->orWhereHas('act', fn ($a) => $a->where('title', 'like', $like)->orWhere('short_title', 'like', $like))))
                ->when($q !== '', fn ($w) => $w->orderByRaw('number = ? DESC', [$number]))
                ->orderBy('legal_act_id')->orderBy('sort_key')->paginate(25)->withQueryString()->through(fn (LegalSection $s) => $s->toListItem());
        }

        return Inertia::render('Workspace/LegalTools/Library', [
            'acts' => LegalAct::query()->published()
                ->when(! empty($filters['category']), fn ($w) => $w->where('category', $filters['category']))
                ->withCount(['sections' => fn ($s) => $s->published()])->orderBy('sort_order')->get()
                ->map(fn (LegalAct $a) => $a->toListItem() + ['sections_count' => $a->sections_count]),
            'guides' => LegalGuide::query()->published()->orderBy('sort_order')->get()
                ->map(fn (LegalGuide $g) => ['slug' => $g->slug, 'category' => $g->category, 'title' => $g->localized('title'), 'summary' => $g->localized('summary'), 'icon' => $g->icon]),
            'sections' => $sections,
            'filters' => ['q' => $q ?: null, 'category' => $filters['category'] ?? null, 'act' => $filters['act'] ?? null],
            'categories' => collect(['constitutional', 'criminal', 'civil', 'family', 'property', 'evidence', 'revenue', 'procedure'])->map(fn ($c) => ['value' => $c, 'label' => LegalAct::categoryLabel($c)]),
            'recentSections' => $this->recentSections($request),
        ]);
    }

    public function act(LegalAct $act): Response
    {
        $this->authorize('useTools', SavedCalculation::class);
        abort_unless($act->status->value === 'published', 404);

        return Inertia::render('Workspace/LegalTools/Act', [
            'act' => $act->toListItem() + ['source_url' => $act->source_url, 'reviewed_at' => ($act->reviewed_at ?? $act->published_at)?->toDateString(), 'outdated' => $act->isOutdated()],
            'sections' => $act->sections()->published()->get()->map(fn (LegalSection $s) => $s->toListItem()),
        ]);
    }

    public function section(Request $request, LegalAct $act, LegalSection $section): Response
    {
        $this->authorize('useTools', SavedCalculation::class);
        abort_unless($act->status->value === 'published' && $section->status->value === 'published' && $section->legal_act_id === $act->id, 404);
        $this->usage->record($request->user(), 'section', (string) $section->id);
        $section->setRelation('act', $act);

        $siblings = $act->sections()->published()->get(['id', 'number', 'heading', 'heading_ur', 'sort_key']);
        $index = $siblings->search(fn ($s) => $s->id === $section->id);
        $nav = fn ($s) => $s ? ['id' => $s->id, 'number' => $s->number, 'heading' => $s->localized('heading')] : null;
        $related = collect($section->related_sections ?? [])->map(function (string $ref) use ($siblings) {
            $match = $siblings->first(fn ($s) => strcasecmp($s->number, $ref) === 0);

            return ['label' => $ref, 'id' => $match?->id, 'heading' => $match?->localized('heading')];
        });

        return Inertia::render('Workspace/LegalTools/Section', [
            'act' => $act->toListItem() + ['source_url' => $act->source_url],
            'section' => $section->toListItem() + [
                'explanation' => $section->explanation,
                'explanation_ur' => $section->explanation_ur,
                'heading_ur' => $section->heading_ur,
                'case_law' => collect($section->case_law ?? [])->where('verified', true)->values(),
                'unverified_case_law' => collect($section->case_law ?? [])->where('verified', '!=', true)->count(),
                'keywords' => $section->keywords,
                'source_reference' => $section->source_reference,
                'reviewed_at' => ($section->reviewed_at ?? $section->published_at)?->toDateString(),
                'outdated' => $section->isOutdated(),
            ],
            'related' => $related,
            'previous' => $index !== false && $index > 0 ? $nav($siblings[$index - 1]) : null,
            'next' => $index !== false ? $nav($siblings->get($index + 1)) : null,
        ]);
    }

    public function guide(Request $request, LegalGuide $guide): Response
    {
        $this->authorize('useTools', SavedCalculation::class);
        abort_unless($guide->status->value === 'published', 404);
        $this->usage->record($request->user(), 'guide', $guide->slug);
        $acts = LegalAct::query()->published()->whereIn('slug', collect($guide->references ?? [])->pluck('act')->filter())->get()->keyBy('slug');

        return Inertia::render('Workspace/LegalTools/Guide', [
            'guide' => [
                'slug' => $guide->slug,
                'category' => $guide->category,
                'icon' => $guide->icon,
                'title' => $guide->title,
                'title_ur' => $guide->title_ur,
                'summary' => $guide->summary,
                'summary_ur' => $guide->summary_ur,
                'sections' => $guide->sections ?? [],
                'faqs' => $guide->faqs ?? [],
                'references' => collect($guide->references ?? [])->map(function (array $ref) use ($acts) {
                    $act = isset($ref['act']) ? $acts->get($ref['act']) : null;
                    $section = $act && isset($ref['section']) ? $act->sections()->published()->where('number', $ref['section'])->first(['id']) : null;

                    return ['label' => $ref['label'], 'act' => $act?->slug, 'section_id' => $section?->id];
                }),
                'reviewed_at' => ($guide->reviewed_at ?? $guide->published_at)?->toDateString(),
                'outdated' => $guide->isOutdated(),
            ],
            'tools' => collect(app(ToolRegistry::class)->summaries())->where('guide', $guide->slug)->values(),
            'others' => LegalGuide::query()->published()->where('id', '!=', $guide->id)->orderBy('sort_order')->get()
                ->map(fn (LegalGuide $g) => ['slug' => $g->slug, 'title' => $g->localized('title'), 'icon' => $g->icon]),
        ]);
    }

    private function publishedSections(): Builder
    {
        return LegalSection::query()->published()->whereHas('act', fn ($a) => $a->published());
    }

    /** @return list<array<string, mixed>> */
    private function recentSections(Request $request): array
    {
        $ids = array_map('intval', $this->usage->recent($request->user(), 'section', 6));

        return $this->publishedSections()->with('act')->whereIn('id', $ids)->get()
            ->sortBy(fn ($s) => array_search($s->id, $ids, true))->values()->map->toListItem()->all();
    }

    private function escape(string $value): string
    {
        return str_replace(['%', '_'], ['\%', '\_'], $value);
    }
}
