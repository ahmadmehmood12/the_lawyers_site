<?php

namespace App\Http\Controllers\Workspace\LegalTools;

use App\Http\Controllers\Controller;
use App\Models\SavedCalculation;
use App\Services\LegalTools\CalculationReport;
use App\Services\LegalTools\ToolRegistry;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\Response as HttpResponse;

/**
 * A member's saved calculations: save, list, open, edit (re-run with new inputs), duplicate, delete
 * and PDF. Private to the member who saved them (SavedCalculationPolicy, 404 for anyone else).
 */
class SavedCalculationController extends Controller
{
    public function __construct(private ToolRegistry $tools) {}

    public function index(Request $request): Response
    {
        $this->authorize('useTools', SavedCalculation::class);
        $filters = $request->validate(['tool' => ['nullable', Rule::in($this->tools->keys())], 'q' => ['nullable', 'string', 'max:100']]);
        $names = collect($this->tools->summaries())->pluck('name', 'key');

        $page = $this->mine($request)
            ->when($filters['tool'] ?? null, fn ($q, $tool) => $q->where('tool', $tool))
            ->when($filters['q'] ?? null, fn ($q, $s) => $q->where('title', 'like', '%'.str_replace(['%', '_'], ['\%', '\_'], $s).'%'))
            ->latest('updated_at')->paginate(20)->withQueryString()
            ->through(fn (SavedCalculation $c) => $this->listItem($c, $names->get($c->tool, $c->tool)));

        return Inertia::render('Workspace/LegalTools/Calculations', [
            'calculations' => $page,
            'filters' => ['tool' => $filters['tool'] ?? null, 'q' => $filters['q'] ?? null],
            'tools' => $names->map(fn ($name, $key) => ['value' => $key, 'label' => $name])->values(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $this->authorize('useTools', SavedCalculation::class);
        $data = $request->validate([
            'tool' => ['required', Rule::in($this->tools->keys())],
            'title' => ['required', 'string', 'max:160'],
            'reference' => ['nullable', 'string', 'max:255'],
            'inputs' => ['required', 'array'],
        ]);
        $tool = $this->tools->findOrFail($data['tool']);
        $input = $tool->validate($data['inputs'], 'inputs.');
        $result = $tool->calculate($input);

        $calculation = SavedCalculation::query()->create([
            'organization_id' => $this->organization()->id,
            'user_id' => $request->user()->id,
            'tool' => $tool->key(),
            'title' => $data['title'],
            'reference' => $data['reference'] ?? null,
            'inputs' => $input,
            'result' => $result,
            'result_status' => $result['status'] ?? 'ok',
        ]);

        return redirect()->route('legal-tools.calculations.show', $calculation)->with('success', __('Calculation saved.'));
    }

    public function show(SavedCalculation $calculation): Response
    {
        $this->authorize('view', $calculation);
        $tool = $this->tools->findOrFail($calculation->tool);

        return Inertia::render('Workspace/LegalTools/Calculation', [
            'calculation' => $this->listItem($calculation, $tool->name()) + [
                'reference' => $calculation->reference,
                'inputs' => $calculation->inputs,
                'input_summary' => $tool->inputSummary($calculation->inputs, true),
                'result' => $calculation->result,
                'created_at' => $calculation->created_at->toIso8601String(),
            ],
            'tool' => $tool->summary(),
        ]);
    }

    /** Rename / change the reference, or re-run with new inputs (inputs present). */
    public function update(Request $request, SavedCalculation $calculation): RedirectResponse
    {
        $this->authorize('update', $calculation);
        $data = $request->validate([
            'title' => ['required', 'string', 'max:160'],
            'reference' => ['nullable', 'string', 'max:255'],
            'inputs' => ['sometimes', 'array'],
            'recalculate' => ['sometimes', 'boolean'],
        ]);
        $tool = $this->tools->findOrFail($calculation->tool);
        $attributes = ['title' => $data['title'], 'reference' => $data['reference'] ?? null];

        if (array_key_exists('inputs', $data) || ($data['recalculate'] ?? false)) {
            $input = $tool->validate($data['inputs'] ?? $calculation->inputs, 'inputs.');
            $result = $tool->calculate($input);
            $attributes += ['inputs' => $input, 'result' => $result, 'result_status' => $result['status'] ?? 'ok'];
        }
        $calculation->update($attributes);

        return redirect()->route('legal-tools.calculations.show', $calculation)->with('success', __('Calculation updated.'));
    }

    public function duplicate(SavedCalculation $calculation): RedirectResponse
    {
        $this->authorize('view', $calculation);
        $copy = $calculation->replicate();
        $copy->title = str(__(':title (copy)', ['title' => $calculation->title]))->limit(160, '')->toString();
        $copy->save();

        return redirect()->route('legal-tools.calculations.show', $copy)->with('success', __('Calculation duplicated.'));
    }

    public function destroy(SavedCalculation $calculation): RedirectResponse
    {
        $this->authorize('delete', $calculation);
        $calculation->delete();

        return redirect()->route('legal-tools.calculations.index')->with('success', __('Calculation deleted.'));
    }

    public function pdf(Request $request, SavedCalculation $calculation, CalculationReport $report): HttpResponse
    {
        $this->authorize('view', $calculation);
        $tool = $this->tools->findOrFail($calculation->tool);

        return $report->download($tool, $calculation->inputs, $calculation->result, [
            'title' => $calculation->title,
            'include_personal' => $request->boolean('include_personal'),
            'reference' => $calculation->reference,
            'user' => $request->user(),
        ]);
    }

    private function mine(Request $request): Builder
    {
        return SavedCalculation::query()->forOrganization($this->organization())->where('user_id', $request->user()->id);
    }

    /** @return array<string, mixed> */
    private function listItem(SavedCalculation $c, string $toolName): array
    {
        return [
            'id' => $c->id,
            'tool' => $c->tool,
            'tool_name' => $toolName,
            'title' => $c->title,
            'status' => $c->result_status,
            'headline' => $c->result['headline'] ?? null,
            'updated_at' => $c->updated_at->toIso8601String(),
        ];
    }
}
