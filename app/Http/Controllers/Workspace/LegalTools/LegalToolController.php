<?php

namespace App\Http\Controllers\Workspace\LegalTools;

use App\Http\Controllers\Controller;
use App\Models\LegalAct;
use App\Models\LegalGuide;
use App\Models\LegalSection;
use App\Models\LegalTerm;
use App\Models\SavedCalculation;
use App\Services\LegalTools\CalculationReport;
use App\Services\LegalTools\ToolRegistry;
use App\Services\LegalTools\UsageTracker;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\Response as HttpResponse;

/**
 * Legal Tools landing page and calculators (docs/Modules/Legal-Tools.md). The form is rendered from
 * the tool's field schema; every calculation runs on the server (LegalTool::calculate) and is
 * returned as JSON, so the browser and the app never hold legal rules or rates.
 */
class LegalToolController extends Controller
{
    public function __construct(private ToolRegistry $tools, private UsageTracker $usage) {}

    public function index(Request $request): Response
    {
        $this->authorize('useTools', SavedCalculation::class);
        $user = $request->user();
        $q = trim((string) $request->query('q', ''));
        $byKey = collect($this->tools->summaries())->keyBy('key');
        $pick = fn (array $keys) => collect($keys)->map(fn ($k) => $byKey->get($k))->filter()->values();
        $recentTerms = $this->usage->recent($user, 'term', 6);

        return Inertia::render('Workspace/LegalTools/Index', [
            'categories' => ToolRegistry::categories(),
            'tools' => $byKey->values(),
            'recentTools' => $pick($this->usage->recent($user, 'tool', 4)),
            'popularTools' => $pick(ToolRegistry::POPULAR),
            'recentTerms' => LegalTerm::query()->published()->whereIn('slug', $recentTerms)->get()
                ->sortBy(fn ($t) => array_search($t->slug, $recentTerms, true))->values()->map->toListItem(),
            'guides' => LegalGuide::query()->published()->orderBy('sort_order')->get(['slug', 'category', 'title', 'title_ur', 'summary', 'summary_ur', 'icon'])
                ->map(fn (LegalGuide $g) => ['slug' => $g->slug, 'category' => $g->category, 'title' => $g->localized('title'), 'summary' => $g->localized('summary'), 'icon' => $g->icon]),
            'counts' => [
                'terms' => LegalTerm::query()->published()->count(),
                'acts' => LegalAct::query()->published()->count(),
                'sections' => LegalSection::query()->published()->whereHas('act', fn ($a) => $a->published())->count(),
                'saved' => SavedCalculation::query()->forOrganization($this->organization())->where('user_id', $user->id)->count(),
            ],
            'q' => $q,
            'results' => $q === '' ? null : $this->search($q),
        ]);
    }

    public function show(Request $request, string $tool): Response
    {
        $this->authorize('useTools', SavedCalculation::class);
        $legalTool = $this->tools->findOrFail($tool);
        $this->usage->record($request->user(), 'tool', $legalTool->key());

        $editing = null;
        if ($request->filled('calculation')) {
            $calculation = SavedCalculation::query()->forOrganization($this->organization())->findOrFail($request->integer('calculation'));
            $this->authorize('update', $calculation);
            abort_unless($calculation->tool === $legalTool->key(), 404);
            $editing = ['id' => $calculation->id, 'title' => $calculation->title, 'reference' => $calculation->reference, 'inputs' => $calculation->inputs];
        }
        $guide = $legalTool->guide() ? LegalGuide::query()->published()->where('slug', $legalTool->guide())->first() : null;

        return Inertia::render('Workspace/LegalTools/Tool', [
            'tool' => $legalTool->schema(),
            'editing' => $editing,
            'guide' => $guide ? ['slug' => $guide->slug, 'title' => $guide->localized('title'), 'summary' => $guide->localized('summary')] : null,
            'saved' => SavedCalculation::query()->forOrganization($this->organization())->where('user_id', $request->user()->id)->where('tool', $legalTool->key())
                ->latest('updated_at')->limit(5)->get(['id', 'title', 'result_status', 'updated_at'])
                ->map(fn (SavedCalculation $c) => ['id' => $c->id, 'title' => $c->title, 'status' => $c->result_status, 'updated_at' => $c->updated_at->toIso8601String()]),
            'related' => collect($this->tools->summaries())->where('category', $legalTool->category())->where('key', '!=', $legalTool->key())->values(),
        ]);
    }

    /** Runs the calculation for the inputs on the form (nothing is stored). */
    public function calculate(Request $request, string $tool): JsonResponse
    {
        $this->authorize('useTools', SavedCalculation::class);
        $legalTool = $this->tools->findOrFail($tool);
        $input = $legalTool->validate((array) $request->input('inputs', []), 'inputs.');

        return response()->json([
            'result' => $legalTool->calculate($input),
            'inputs' => $input,
            'input_summary' => $legalTool->inputSummary($input, true),
        ]);
    }

    /** Printable PDF of an unsaved calculation. Names and matter details only when the member ticks it. */
    public function pdf(Request $request, string $tool, CalculationReport $report): HttpResponse
    {
        $this->authorize('useTools', SavedCalculation::class);
        $legalTool = $this->tools->findOrFail($tool);
        $raw = $request->input('inputs');
        if (! is_array($raw) && is_string($request->input('payload'))) {
            $raw = json_decode($request->input('payload'), true);
        }
        $input = $legalTool->validate(is_array($raw) ? $raw : [], 'inputs.');

        return $report->download($legalTool, $input, $legalTool->calculate($input), [
            'title' => $legalTool->name(),
            'include_personal' => $request->boolean('include_personal'),
            'user' => $request->user(),
        ]);
    }

    /**
     * Landing-page search across tools, dictionary, statute sections and guides.
     *
     * @return array<string, mixed>
     */
    private function search(string $q): array
    {
        $like = '%'.str_replace(['%', '_'], ['\%', '\_'], $q).'%';
        $needle = mb_strtolower($q);

        return [
            'tools' => collect($this->tools->summaries())->filter(fn ($t) => str_contains(mb_strtolower($t['name'].' '.$t['description']), $needle))->values(),
            'terms' => LegalTerm::query()->published()
                ->where(fn ($w) => $w->where('term', 'like', $like)->orWhere('term_ur', 'like', $like)->orWhere('summary', 'like', $like))
                ->orderByRaw('term LIKE ? DESC', [$q.'%'])->orderBy('term')->limit(8)->get()->map->toListItem(),
            'sections' => LegalSection::query()->published()->whereHas('act', fn ($a) => $a->published())->with('act')
                ->where(fn ($w) => $w->where('number', $q)->orWhere('heading', 'like', $like)->orWhere('keywords', 'like', $like)->orWhere('heading_ur', 'like', $like))
                ->orderByRaw('number = ? DESC', [$q])->limit(8)->get()->map->toListItem(),
            'guides' => LegalGuide::query()->published()
                ->where(fn ($w) => $w->where('title', 'like', $like)->orWhere('title_ur', 'like', $like)->orWhere('summary', 'like', $like))
                ->limit(5)->get()->map(fn (LegalGuide $g) => ['slug' => $g->slug, 'title' => $g->localized('title'), 'summary' => $g->localized('summary')]),
        ];
    }
}
