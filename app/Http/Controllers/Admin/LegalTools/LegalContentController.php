<?php

namespace App\Http\Controllers\Admin\LegalTools;

use App\Enums\LegalContentStatus;
use App\Http\Controllers\Controller;
use App\Models\LegalAct;
use App\Models\LegalGuide;
use App\Models\LegalRevision;
use App\Models\LegalRule;
use App\Models\LegalSection;
use App\Models\LegalTerm;
use App\Services\LegalTools\ContentWorkflow;
use App\Services\LegalTools\RuleFormula;
use App\Services\LegalTools\Tools\CourtFeeTool;
use App\Services\LegalTools\Tools\PropertyTransferTool;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Admin → Legal Tools (docs/Modules/Legal-Tools.md#admin): the dictionary, guides, statutes and
 * sections, and calculator rules (court fees, transfer charges, land standards, limitation and
 * notice periods) with jurisdictions, effective dates and sources. Everything moves through
 * ContentWorkflow (draft → under review → published → archived) with a revision history.
 * `legal_content.manage` writes and submits; `legal_content.publish` reviews, publishes, archives, deletes.
 */
class LegalContentController extends Controller
{
    public const TYPES = ['terms' => LegalTerm::class, 'guides' => LegalGuide::class, 'acts' => LegalAct::class, 'sections' => LegalSection::class, 'rules' => LegalRule::class];

    public function __construct(private ContentWorkflow $workflow) {}

    public function overview(): Response
    {
        $statuses = array_map(fn ($s) => $s->value, LegalContentStatus::cases());
        $counts = [];
        $queue = [];
        $outdated = [];
        foreach (self::TYPES as $type => $class) {
            $byStatus = $class::query()->selectRaw('status, COUNT(*) c')->groupBy('status')->pluck('c', 'status');
            $counts[$type] = array_combine($statuses, array_map(fn ($s) => (int) ($byStatus[$s] ?? 0), $statuses));
            $class::query()->where('status', LegalContentStatus::UnderReview->value)->latest('updated_at')->limit(10)->get()
                ->each(function (Model $m) use ($type, &$queue) {
                    $queue[] = $this->brief($type, $m);
                });
            $class::query()->where('status', LegalContentStatus::Published->value)
                ->where(fn ($q) => $q->whereDate('review_due_on', '<', today())->when($type === 'rules', fn ($w) => $w->orWhereDate('effective_to', '<', today())))
                ->limit(20)->get()->each(function (Model $m) use ($type, &$outdated) {
                    $outdated[] = $this->brief($type, $m);
                });
        }

        return Inertia::render('Admin/LegalTools/Overview', [
            'counts' => $counts,
            'queue' => collect($queue)->sortByDesc('updated_at')->take(15)->values(),
            'outdated' => $outdated,
            'recent' => LegalRevision::query()->with('user:id,name')->latest('id')->limit(12)->get()->map(fn (LegalRevision $r) => $r->present() + ['type' => array_search($r->revisable_type, array_map(fn ($c) => (new $c)->getMorphClass(), self::TYPES), true), 'revisable_id' => $r->revisable_id]),
            'canPublish' => ContentWorkflow::canPublish(request()->user()),
        ]);
    }

    public function index(Request $request, string $type): Response
    {
        $class = $this->modelFor($type);
        $filters = $request->validate([
            'search' => ['nullable', 'string', 'max:100'],
            'status' => ['nullable', Rule::in(array_map(fn ($s) => $s->value, LegalContentStatus::cases()))],
            'kind' => ['nullable', Rule::in(LegalRule::KINDS)],
            'jurisdiction' => ['nullable', Rule::in(LegalRule::JURISDICTIONS)],
            'category' => ['nullable', 'string', 'max:60'],
            'act' => ['nullable', 'integer'],
            'outdated' => ['nullable', 'boolean'],
        ]);
        $like = isset($filters['search']) ? '%'.str_replace(['%', '_'], ['\%', '\_'], $filters['search']).'%' : null;

        $query = $class::query()->with('editor:id,name', 'reviewer:id,name', 'publisher:id,name')
            ->when($filters['status'] ?? null, fn ($q, $s) => $q->where('status', $s))
            ->when($filters['outdated'] ?? false, fn ($q) => $q->whereDate('review_due_on', '<', today()))
            ->when($like, fn ($q) => $q->where(fn ($w) => $this->searchColumns($type, $w, $like)));
        match ($type) {
            'rules' => $query->when($filters['kind'] ?? null, fn ($q, $k) => $q->where('kind', $k))->when($filters['jurisdiction'] ?? null, fn ($q, $j) => $q->where('jurisdiction', $j))->orderBy('kind')->orderBy('jurisdiction')->orderBy('sort_order')->orderBy('name'),
            'sections' => $query->with('act:id,slug,short_title,title')->when($filters['act'] ?? null, fn ($q, $a) => $q->where('legal_act_id', $a))->orderBy('legal_act_id')->orderBy('sort_key'),
            'terms' => $query->when($filters['category'] ?? null, fn ($q, $c) => $q->where('category', $c))->orderBy('term'),
            'acts' => $query->withCount('sections')->when($filters['category'] ?? null, fn ($q, $c) => $q->where('category', $c))->orderBy('sort_order'),
            default => $query->when($filters['category'] ?? null, fn ($q, $c) => $q->where('category', $c))->orderBy('sort_order'),
        };

        return Inertia::render('Admin/LegalTools/Manage', [
            'type' => $type,
            'rows' => $query->paginate(30)->withQueryString()->through(fn (Model $m) => $this->row($type, $m)),
            'filters' => array_filter($filters, fn ($v) => $v !== null && $v !== ''),
            'options' => $this->options($type),
            'canPublish' => ContentWorkflow::canPublish($request->user()),
            'counts' => $class::query()->selectRaw('status, COUNT(*) c')->groupBy('status')->pluck('c', 'status'),
        ]);
    }

    public function store(Request $request, string $type): RedirectResponse
    {
        $class = $this->modelFor($type);
        $item = $this->workflow->create($class, $this->validated($request, $type), $request->user(), $request->input('note'));

        return back()->with('success', __('Saved as a draft. Send it for review when ready.'))->with('legal_item_id', $item->getKey());
    }

    public function update(Request $request, string $type, int $id): RedirectResponse
    {
        $item = $this->find($type, $id);
        $wasPublished = $item->status === LegalContentStatus::Published;
        $this->workflow->update($item, $this->validated($request, $type, $item), $request->user(), $request->input('note'));

        return back()->with('success', $wasPublished && $item->status === LegalContentStatus::UnderReview
            ? __('Saved. The change was sent back for review and the item is hidden until a reviewer publishes it again.')
            : __('Saved.'));
    }

    public function status(Request $request, string $type, int $id): RedirectResponse
    {
        $data = $request->validate(['to' => ['required', Rule::enum(LegalContentStatus::class)], 'note' => ['nullable', 'string', 'max:1000']]);
        $item = $this->find($type, $id);
        $to = LegalContentStatus::from($data['to']);
        $to === LegalContentStatus::Published && $this->ensurePublishable($type, $item);
        $this->workflow->transition($item, $to, $request->user(), $data['note'] ?? null);

        return back()->with('success', __('Status changed to :status.', ['status' => $to->label()]));
    }

    public function bulk(Request $request, string $type): RedirectResponse
    {
        $class = $this->modelFor($type);
        $data = $request->validate([
            'ids' => ['required', 'array', 'min:1', 'max:200'], 'ids.*' => ['integer'],
            'to' => ['required', Rule::enum(LegalContentStatus::class)], 'note' => ['nullable', 'string', 'max:1000'],
        ]);
        $to = LegalContentStatus::from($data['to']);
        $done = 0;
        $skipped = [];
        foreach ($class::query()->whereIn('id', $data['ids'])->get() as $item) {
            try {
                $to === LegalContentStatus::Published && $this->ensurePublishable($type, $item);
                $this->workflow->transition($item, $to, $request->user(), $data['note'] ?? null);
                $done++;
            } catch (ValidationException $e) {
                $skipped[] = $this->label($type, $item).': '.collect($e->errors())->flatten()->first();
            }
        }

        return back()->with($done > 0 ? 'success' : 'error', trim(__(':done item(s) changed to :status.', ['done' => $done, 'status' => $to->label()]).($skipped ? ' '.__('Skipped: :list', ['list' => implode('; ', array_slice($skipped, 0, 5))]) : '')));
    }

    public function destroy(Request $request, string $type, int $id): RedirectResponse
    {
        abort_unless(ContentWorkflow::canPublish($request->user()), 403, __('Only a legal reviewer can delete content.'));
        $item = $this->find($type, $id);
        if ($item->status === LegalContentStatus::Published) {
            return back()->with('error', __('Archive published content instead of deleting it, so the history is kept.'));
        }
        $this->workflow->delete($item, $request->user());

        return back()->with('success', __('Deleted.'));
    }

    /** Amendment history of one item (JSON for the history dialog). */
    public function history(string $type, int $id): JsonResponse
    {
        $item = $this->find($type, $id);

        return response()->json(['history' => $item->revisions()->with('user:id,name')->limit(100)->get()->map->present()]);
    }

    /** @return class-string<Model> */
    private function modelFor(string $type): string
    {
        return self::TYPES[$type] ?? abort(404);
    }

    private function find(string $type, int $id): Model
    {
        return $this->modelFor($type)::query()->findOrFail($id);
    }

    private function searchColumns(string $type, Builder $w, string $like): void
    {
        $columns = match ($type) {
            'terms' => ['term', 'term_ur', 'slug', 'summary'],
            'guides' => ['title', 'title_ur', 'slug', 'summary'],
            'acts' => ['title', 'short_title', 'slug'],
            'sections' => ['number', 'heading', 'heading_ur', 'keywords'],
            default => ['name', 'name_ur', 'code', 'legal_provision', 'source_reference'],
        };
        foreach ($columns as $i => $column) {
            $i === 0 ? $w->where($column, 'like', $like) : $w->orWhere($column, 'like', $like);
        }
    }

    /** Every field the editor needs, plus workflow facts. @return array<string, mixed> */
    private function row(string $type, Model $m): array
    {
        $fields = collect($m->getFillable())->reject(fn ($f) => in_array($f, ['status', 'created_by', 'updated_by', 'reviewed_by', 'reviewed_at', 'published_by', 'published_at'], true))
            ->mapWithKeys(fn ($f) => [$f => $m->getAttribute($f) instanceof \DateTimeInterface ? $m->getAttribute($f)->format('Y-m-d') : $m->getAttribute($f)])->all();

        return ['id' => $m->getKey(), 'label' => $this->label($type, $m), 'workflow' => $m->workflowSummary()] + $fields + match ($type) {
            'sections' => ['act_label' => $m->act?->short_title ?? $m->act?->title],
            'acts' => ['sections_count' => $m->sections_count ?? null],
            default => [],
        };
    }

    /** @return array<string, mixed> */
    private function brief(string $type, Model $m): array
    {
        return ['type' => $type, 'id' => $m->getKey(), 'label' => $this->label($type, $m), 'status' => $m->status->value, 'updated_at' => $m->updated_at?->toIso8601String(), 'review_due_on' => $m->review_due_on?->toDateString()];
    }

    private function label(string $type, Model $m): string
    {
        return match ($type) {
            'terms' => $m->term,
            'guides', 'acts' => $m->title,
            'sections' => trim(($m->act?->short_title ?? '').' '.$m->number.' — '.$m->heading),
            default => $m->name.' ('.LegalRule::jurisdictionLabel($m->jurisdiction).')',
        };
    }

    /** Select options for the editor and filters. @return array<string, mixed> */
    private function options(string $type): array
    {
        $opt = fn (array $values, callable $label) => array_map(fn ($v) => ['value' => $v, 'label' => $label($v)], $values);

        return [
            'statuses' => LegalContentStatus::options(),
            'jurisdictions' => LegalRule::jurisdictionOptions(),
            'termCategories' => $opt(LegalTerm::CATEGORIES, [LegalTerm::class, 'categoryLabel']),
            'guideCategories' => $opt(LegalGuide::CATEGORIES, fn ($c) => ucfirst($c)),
            'actCategories' => $opt(['constitutional', 'criminal', 'civil', 'family', 'property', 'evidence', 'revenue', 'procedure'], [LegalAct::class, 'categoryLabel']),
            'acts' => $type === 'sections' || $type === 'guides' ? LegalAct::query()->orderBy('sort_order')->get(['id', 'slug', 'title', 'short_title'])->map(fn ($a) => ['value' => $a->id, 'slug' => $a->slug, 'label' => $a->short_title ?? $a->title]) : [],
            'kinds' => $opt(LegalRule::KINDS, fn ($k) => match ($k) {
                'court_fee' => __('Court fee'), 'property_transfer' => __('Property transfer charge'), 'land_standard' => __('Land measurement standard'),
                'limitation' => __('Limitation period'), default => __('Notice period'),
            }),
            'courtTypes' => $opt(CourtFeeTool::COURT_TYPES, [CourtFeeTool::class, 'courtTypeLabel']),
            'feeCategories' => $opt(CourtFeeTool::CATEGORIES, [CourtFeeTool::class, 'categoryLabel']),
            'propertyTypes' => PropertyTransferTool::PROPERTY_TYPES,
            'areaTypes' => PropertyTransferTool::AREA_TYPES,
        ];
    }

    /** @return array<string, mixed> */
    private function validated(Request $request, string $type, ?Model $item = null): array
    {
        $id = $item?->getKey();
        $date = ['nullable', 'date_format:Y-m-d'];
        $text = fn (int $max = 5000) => ['nullable', 'string', 'max:'.$max];
        $slug = fn (string $table) => ['required', 'string', 'max:160', 'regex:/^[a-z0-9]+(?:-[a-z0-9]+)*$/', Rule::unique($table, 'slug')->ignore($id)];

        $data = match ($type) {
            'terms' => $request->validate([
                'slug' => $slug('legal_terms'), 'term' => ['required', 'string', 'max:255'], 'term_ur' => $text(255),
                'category' => ['required', Rule::in(LegalTerm::CATEGORIES)], 'summary' => ['required', 'string', 'max:2000'], 'summary_ur' => $text(2000),
                'definition' => $text(), 'definition_ur' => $text(), 'provision' => $text(500), 'example' => $text(2000), 'example_ur' => $text(2000),
                'related_terms' => ['nullable', 'array', 'max:20'], 'related_terms.*' => ['string', 'max:160'],
                'related_topics' => ['nullable', 'array', 'max:20'], 'related_topics.*' => ['string', 'max:160'],
                'source_reference' => $text(1000), 'review_due_on' => $date,
            ]),
            'guides' => $request->validate([
                'slug' => $slug('legal_guides'), 'category' => ['required', Rule::in(LegalGuide::CATEGORIES)], 'title' => ['required', 'string', 'max:255'], 'title_ur' => $text(255),
                'summary' => ['required', 'string', 'max:2000'], 'summary_ur' => $text(2000), 'jurisdiction' => ['required', Rule::in(LegalRule::JURISDICTIONS)],
                'icon' => ['nullable', 'string', 'max:40'], 'sort_order' => ['nullable', 'integer', 'min:0', 'max:10000'],
                'sections' => ['required', 'array', 'min:1', 'max:40'], 'sections.*.heading' => ['required', 'string', 'max:255'], 'sections.*.heading_ur' => $text(255),
                'sections.*.body' => ['required', 'string', 'max:10000'], 'sections.*.body_ur' => $text(10000),
                'faqs' => ['nullable', 'array', 'max:40'], 'faqs.*.q' => ['required', 'string', 'max:500'], 'faqs.*.q_ur' => $text(500), 'faqs.*.a' => ['required', 'string', 'max:3000'], 'faqs.*.a_ur' => $text(3000),
                'references' => ['nullable', 'array', 'max:40'], 'references.*.label' => ['required', 'string', 'max:255'], 'references.*.act' => ['nullable', 'string', 'max:160'], 'references.*.section' => ['nullable', 'string', 'max:40'],
                'source_reference' => $text(1000), 'review_due_on' => $date,
            ]),
            'acts' => $request->validate([
                'slug' => $slug('legal_acts'), 'title' => ['required', 'string', 'max:255'], 'title_ur' => $text(255), 'short_title' => $text(60),
                'year' => ['nullable', 'integer', 'min:1800', 'max:2100'], 'jurisdiction' => ['required', Rule::in(LegalRule::JURISDICTIONS)],
                'category' => ['required', Rule::in(['constitutional', 'criminal', 'civil', 'family', 'property', 'evidence', 'revenue', 'procedure'])],
                'description' => $text(2000), 'description_ur' => $text(2000), 'source_url' => ['nullable', 'url', 'max:1000'], 'source_reference' => $text(1000),
                'sort_order' => ['nullable', 'integer', 'min:0', 'max:10000'], 'review_due_on' => $date,
            ]),
            'sections' => $request->validate([
                'legal_act_id' => ['required', 'integer', Rule::exists('legal_acts', 'id')],
                'number' => ['required', 'string', 'max:40', Rule::unique('legal_sections', 'number')->where('legal_act_id', $request->integer('legal_act_id'))->ignore($id)],
                'heading' => ['required', 'string', 'max:255'], 'heading_ur' => $text(255), 'explanation' => ['required', 'string', 'max:10000'], 'explanation_ur' => $text(10000),
                'related_sections' => ['nullable', 'array', 'max:30'], 'related_sections.*' => ['string', 'max:40'],
                'case_law' => ['nullable', 'array', 'max:30'], 'case_law.*.citation' => ['required', 'string', 'max:255'], 'case_law.*.note' => $text(1000), 'case_law.*.verified' => ['boolean'],
                'keywords' => $text(500), 'source_reference' => $text(1000), 'review_due_on' => $date,
            ]),
            default => $this->validatedRule($request, $date, $text),
        };

        if ($type === 'sections') {
            $data['sort_key'] = LegalSection::sortKeyFor($data['number']);
        }
        foreach (['sort_order'] as $f) {
            if (array_key_exists($f, $data) && $data[$f] === null) {
                $data[$f] = 0;
            }
        }

        return $data;
    }

    /** @return array<string, mixed> */
    private function validatedRule(Request $request, array $date, callable $text): array
    {
        $kind = $request->input('kind');
        $number = ['nullable', 'numeric', 'min:0', 'max:1000000000000'];
        $base = $request->validate([
            'kind' => ['required', Rule::in(LegalRule::KINDS)], 'jurisdiction' => ['required', Rule::in(LegalRule::JURISDICTIONS)],
            'code' => ['required', 'string', 'max:120', 'regex:/^[a-z0-9]+(?:[-_][a-z0-9]+)*$/'], 'name' => ['required', 'string', 'max:255'], 'name_ur' => $text(255),
            'category' => ['nullable', 'string', 'max:60', Rule::when($kind === 'court_fee', [Rule::in(CourtFeeTool::CATEGORIES)])],
            'court_type' => ['nullable', 'string', 'max:60', Rule::when($kind === 'court_fee', [Rule::in(CourtFeeTool::COURT_TYPES)])],
            'legal_provision' => $text(255), 'schedule_reference' => $text(255), 'source_reference' => $text(1000), 'source_url' => ['nullable', 'url', 'max:1000'],
            'notes' => $text(2000), 'notes_ur' => $text(2000), 'effective_from' => $date, 'effective_to' => [...$date, 'after_or_equal:effective_from'],
            'review_due_on' => $date, 'sort_order' => ['nullable', 'integer', 'min:0', 'max:10000'], 'config' => ['required', 'array'],
        ]);

        $config = match ($kind) {
            'land_standard' => $request->validate(['config.marla_sqft' => ['required', 'numeric', 'min:100', 'max:500'], 'config.kanal_marla' => ['required', 'integer', 'min:1', 'max:100']])['config'],
            'limitation' => $request->validate(['config.period' => ['required', 'integer', 'min:1', 'max:10000'], 'config.unit' => ['required', Rule::in(['days', 'months', 'years'])], 'config.starts_from' => ['required', 'string', 'max:500'], 'config.starts_from_ur' => $text(500), 'config.condonable' => ['boolean']])['config'],
            'notice_period' => $request->validate(['config.period' => ['required', 'integer', 'min:1', 'max:3650'], 'config.unit' => ['required', Rule::in(['days', 'months'])], 'config.basis' => $text(1000)])['config'],
            default => $request->validate([
                'config.type' => ['required', Rule::in(['fixed', 'percentage', 'slabs', 'manual'])],
                'config.amount' => $number, 'config.rate' => ['nullable', 'numeric', 'min:0', 'max:100'], 'config.filer_rate' => ['nullable', 'numeric', 'min:0', 'max:100'],
                'config.non_filer_rate' => ['nullable', 'numeric', 'min:0', 'max:100'], 'config.late_filer_rate' => ['nullable', 'numeric', 'min:0', 'max:100'],
                'config.slabs' => ['nullable', 'array', 'max:40'], 'config.slabs.*.from' => ['required', 'numeric', 'min:0'], 'config.slabs.*.to' => $number,
                'config.slabs.*.base' => $number, 'config.slabs.*.rate' => ['nullable', 'numeric', 'min:0', 'max:100'], 'config.slabs.*.per' => $number, 'config.slabs.*.per_amount' => $number,
                'config.min' => $number, 'config.max' => $number, 'config.rounding' => ['nullable', Rule::in(['none', 'nearest', 'ceil'])],
                'config.exemptions' => ['nullable', 'array', 'max:20'], 'config.exemptions.*' => ['string', 'max:500'],
                'config.value_basis' => ['nullable', Rule::in(['higher', 'declared', 'official'])], 'config.payer' => ['nullable', Rule::in(['buyer', 'seller'])],
                'config.property_types' => ['nullable', 'array'], 'config.property_types.*' => [Rule::in(PropertyTransferTool::PROPERTY_TYPES)],
                'config.area_types' => ['nullable', 'array'], 'config.area_types.*' => [Rule::in(PropertyTransferTool::AREA_TYPES)],
            ])['config'],
        };
        $base['config'] = $config;
        $base['sort_order'] ??= 0;

        return $base;
    }

    /**
     * Accuracy gate before publishing: a rule must cite its source, have a start date if it is a fee
     * or tax, and have every number filled in (a formula with blanks would only ever say "manual").
     */
    private function ensurePublishable(string $type, Model $item): void
    {
        if ($type !== 'rules') {
            return;
        }
        /** @var LegalRule $item */
        $problems = [];
        if ($item->kind !== 'land_standard' && blank($item->legal_provision) && blank($item->source_reference)) {
            $problems[] = __('add the legal provision or source');
        }
        if (in_array($item->kind, ['court_fee', 'property_transfer'], true)) {
            if (! $item->effective_from) {
                $problems[] = __('add the date it is in force from');
            }
            $config = $item->config ?? [];
            $complete = ($config['type'] ?? 'manual') === 'manual' || (app(RuleFormula::class)->evaluate($config, 100000, ['status' => 'filer'])['complete'] && app(RuleFormula::class)->evaluate($config, 100000, ['status' => 'non_filer'])['complete']);
            if (! $complete) {
                $problems[] = __('fill in every rate or amount');
            }
        }
        if ($problems) {
            throw ValidationException::withMessages(['status' => __('Before publishing, :list.', ['list' => implode(', ', $problems)])]);
        }
    }
}
