import { useForm } from '@inertiajs/react';
import { Plus, Save, Trash2 } from 'lucide-react';
import type { ReactNode } from 'react';
import { Alert, Button, Checkbox, Input, Modal, Select, TagInput, Textarea } from '@/Components/ui';
import { useT } from '@/lib/i18n';
import type { ContentType } from './shared';

type Option = { value: string | number; label: string };
export type EditorOptions = {
    jurisdictions: Option[]; termCategories: Option[]; guideCategories: Option[]; actCategories: Option[]; acts: (Option & { slug: string })[];
    kinds: Option[]; courtTypes: Option[]; feeCategories: Option[]; propertyTypes: string[]; areaTypes: string[];
};
type Data = Record<string, unknown>;

const blank: Record<ContentType, Data> = {
    terms: { slug: '', term: '', term_ur: '', category: 'general', summary: '', summary_ur: '', definition: '', definition_ur: '', provision: '', example: '', example_ur: '', related_terms: [], related_topics: [], source_reference: '', review_due_on: '' },
    guides: { slug: '', category: 'family', title: '', title_ur: '', summary: '', summary_ur: '', jurisdiction: 'federal', icon: '', sort_order: 0, sections: [{ heading: '', heading_ur: '', body: '', body_ur: '' }], faqs: [], references: [], source_reference: '', review_due_on: '' },
    acts: { slug: '', title: '', title_ur: '', short_title: '', year: '', jurisdiction: 'federal', category: 'civil', description: '', description_ur: '', source_url: '', source_reference: '', sort_order: 0, review_due_on: '' },
    sections: { legal_act_id: '', number: '', heading: '', heading_ur: '', explanation: '', explanation_ur: '', related_sections: [], case_law: [], keywords: '', source_reference: '', review_due_on: '' },
    rules: { kind: 'court_fee', jurisdiction: 'punjab', code: '', name: '', name_ur: '', category: '', court_type: '', legal_provision: '', schedule_reference: '', source_reference: '', source_url: '', notes: '', notes_ur: '', effective_from: '', effective_to: '', review_due_on: '', sort_order: 0, config: { type: 'percentage', rate: null, min: null, max: null, rounding: 'nearest', exemptions: [] } },
};

const configDefaults: Record<string, Data> = {
    court_fee: { type: 'slabs', slabs: [{ from: 0, to: null, base: null, rate: null, per: null, per_amount: null }], min: null, max: null, rounding: 'ceil', exemptions: [] },
    property_transfer: { type: 'percentage', rate: null, filer_rate: null, non_filer_rate: null, late_filer_rate: null, value_basis: 'higher', payer: 'buyer', property_types: [], area_types: [], min: null, max: null, rounding: 'nearest' },
    land_standard: { marla_sqft: 272.25, kanal_marla: 20 },
    limitation: { period: 3, unit: 'years', starts_from: '', starts_from_ur: '', condonable: false },
    notice_period: { period: 15, unit: 'days', basis: '' },
};

/** Create / edit dialog for one Legal Tools item. Saving keeps the status; a published item edited by a non-reviewer goes back to review. */
export function Editor({ type, row, options, onClose }: { type: ContentType; row: Data | null; options: EditorOptions; onClose: () => void }) {
    const t = useT();
    const initial = { ...blank[type], ...(row ? Object.fromEntries(Object.keys(blank[type]).map((k) => [k, row[k] ?? blank[type][k]])) : {}), note: '' } as Data;
    // eslint-disable-next-line @typescript-eslint/no-explicit-any
    const form = useForm<Record<string, any>>(initial);
    const d = form.data;
    const set = (k: string, v: unknown) => form.setData(k, v as never);
    const err = (k: string) => (form.errors as Record<string, string>)[k];
    const txt = (k: string, label: string, extra: { required?: boolean; urdu?: boolean; hint?: string; type?: string; max?: number } = {}) => (
        <Input label={label} required={extra.required} type={extra.type} value={String(d[k] ?? '')} maxLength={extra.max} hint={extra.hint} onChange={(e) => set(k, e.target.value)} error={err(k)} dir={extra.urdu ? 'rtl' : undefined} lang={extra.urdu ? 'ur' : undefined} className={extra.urdu ? 'font-urdu' : undefined} />
    );
    const area = (k: string, label: string, extra: { required?: boolean; urdu?: boolean; rows?: number; hint?: string } = {}) => (
        <Textarea label={label} required={extra.required} rows={extra.rows ?? 3} value={String(d[k] ?? '')} hint={extra.hint} onChange={(e) => set(k, e.target.value)} error={err(k)} dir={extra.urdu ? 'rtl' : undefined} lang={extra.urdu ? 'ur' : undefined} className={extra.urdu ? 'font-urdu' : undefined} />
    );
    const sel = (k: string, label: string, opts: Option[], extra: { required?: boolean; placeholder?: string; onChange?: (v: string) => void } = {}) => (
        <Select label={label} required={extra.required} options={opts.map((o) => ({ value: String(o.value), label: o.label }))} value={String(d[k] ?? '')} placeholder={extra.placeholder} onChange={(e) => (extra.onChange ? extra.onChange(e.target.value) : set(k, e.target.value))} error={err(k)} />
    );
    const grid = (children: ReactNode) => <div className="grid gap-4 sm:grid-cols-2">{children}</div>;
    const submit = () => {
        const options = { preserveScroll: true, onSuccess: onClose };
        if (row?.id) form.put(route('admin.legal-tools.update', [type, row.id as number]), options);
        else form.post(route('admin.legal-tools.store', type), options);
    };
    const errorList = Object.entries(form.errors as Record<string, string>);

    const body: Record<ContentType, () => ReactNode> = {
        terms: () => (
            <>
                {grid(<>{txt('term', t('Term (English)'), { required: true })}{txt('term_ur', t('Term (Urdu)'), { urdu: true })}{txt('slug', t('Slug'), { required: true, hint: t('Lowercase words joined by hyphens, e.g. pre-arrest-bail') })}{sel('category', t('Category'), options.termCategories, { required: true })}</>)}
                {grid(<>{area('summary', t('Simple explanation (English)'), { required: true })}{area('summary_ur', t('Simple explanation (Urdu)'), { urdu: true })}{area('definition', t('Detailed definition (English)'), { rows: 4 })}{area('definition_ur', t('Detailed definition (Urdu)'), { urdu: true, rows: 4 })}{area('example', t('Example (English)'))}{area('example_ur', t('Example (Urdu)'), { urdu: true })}</>)}
                {txt('provision', t('Relevant law / provision'))}
                {grid(<><TagInput label={t('Related terms (slugs)')} max={20} value={(d.related_terms as string[]) ?? []} onChange={(v) => set('related_terms', v)} error={err('related_terms')} /><TagInput label={t('Related guides (slugs)')} max={20} value={(d.related_topics as string[]) ?? []} onChange={(v) => set('related_topics', v)} error={err('related_topics')} /></>)}
            </>
        ),
        guides: () => (
            <>
                {grid(<>{txt('title', t('Title (English)'), { required: true })}{txt('title_ur', t('Title (Urdu)'), { urdu: true })}{txt('slug', t('Slug'), { required: true })}{sel('category', t('Category'), options.guideCategories, { required: true })}{sel('jurisdiction', t('Jurisdiction'), options.jurisdictions, { required: true })}{txt('icon', t('Icon'), { hint: t('e.g. gem, scale, baby, users') })}</>)}
                {grid(<>{area('summary', t('Summary (English)'), { required: true })}{area('summary_ur', t('Summary (Urdu)'), { urdu: true })}</>)}
                <ListEditor label={t('Sections')} items={(d.sections as Data[]) ?? []} onChange={(v) => set('sections', v)} addLabel={t('Add section')} errors={form.errors as Record<string, string>} errorKey="sections"
                    fields={[{ key: 'heading', label: t('Heading'), required: true }, { key: 'heading_ur', label: t('Heading (Urdu)'), urdu: true }, { key: 'body', label: t('Text (blank line = new paragraph)'), type: 'textarea', required: true }, { key: 'body_ur', label: t('Text (Urdu)'), type: 'textarea', urdu: true }]} />
                <ListEditor label={t('FAQs')} items={(d.faqs as Data[]) ?? []} onChange={(v) => set('faqs', v)} addLabel={t('Add question')} errors={form.errors as Record<string, string>} errorKey="faqs"
                    fields={[{ key: 'q', label: t('Question'), required: true }, { key: 'q_ur', label: t('Question (Urdu)'), urdu: true }, { key: 'a', label: t('Answer'), type: 'textarea', required: true }, { key: 'a_ur', label: t('Answer (Urdu)'), type: 'textarea', urdu: true }]} />
                <ListEditor label={t('References')} items={(d.references as Data[]) ?? []} onChange={(v) => set('references', v)} addLabel={t('Add reference')} errors={form.errors as Record<string, string>} errorKey="references"
                    fields={[{ key: 'label', label: t('Label'), required: true }, { key: 'act', label: t('Statute'), type: 'select', options: options.acts.map((a) => ({ value: a.slug, label: a.label })) }, { key: 'section', label: t('Section number') }]} />
            </>
        ),
        acts: () => (
            <>
                {grid(<>{txt('title', t('Title (English)'), { required: true })}{txt('title_ur', t('Title (Urdu)'), { urdu: true })}{txt('short_title', t('Short title'), { hint: t('e.g. CrPC') })}{txt('year', t('Year'), { type: 'number' })}{txt('slug', t('Slug'), { required: true })}{sel('category', t('Area of law'), options.actCategories, { required: true })}{sel('jurisdiction', t('Jurisdiction'), options.jurisdictions, { required: true })}{txt('source_url', t('Official text URL'), { type: 'url' })}</>)}
                {grid(<>{area('description', t('Description (English)'))}{area('description_ur', t('Description (Urdu)'), { urdu: true })}</>)}
                {txt('sort_order', t('Order'), { type: 'number' })}
            </>
        ),
        sections: () => (
            <>
                {grid(<>{sel('legal_act_id', t('Statute'), options.acts, { required: true })}{txt('number', t('Section / article number'), { required: true, hint: t('e.g. 497, 22-A, Art. 199, O. 39 R. 1') })}{txt('heading', t('Heading (English)'), { required: true })}{txt('heading_ur', t('Heading (Urdu)'), { urdu: true })}</>)}
                {grid(<>{area('explanation', t('Explanation (English)'), { required: true, rows: 6 })}{area('explanation_ur', t('Explanation (Urdu)'), { urdu: true, rows: 6 })}</>)}
                {grid(<><TagInput label={t('Related sections')} max={30} value={(d.related_sections as string[]) ?? []} onChange={(v) => set('related_sections', v)} hint={t('Numbers in the same statute link automatically.')} />{txt('keywords', t('Search keywords'))}</>)}
                <ListEditor label={t('Case law')} items={(d.case_law as Data[]) ?? []} onChange={(v) => set('case_law', v)} addLabel={t('Add judgment')} errors={form.errors as Record<string, string>} errorKey="case_law"
                    hint={t('Only judgments ticked as verified are shown to lawyers. Verify every citation against the law report before ticking.')}
                    fields={[{ key: 'citation', label: t('Citation'), required: true }, { key: 'note', label: t('What it held'), type: 'textarea' }, { key: 'verified', label: t('Citation verified'), type: 'checkbox' }]} />
            </>
        ),
        rules: () => {
            const kind = String(d.kind);
            return (
                <>
                    {grid(<>
                        {sel('kind', t('Rule type'), options.kinds, { required: true, onChange: (v) => form.setData({ ...d, kind: v, config: configDefaults[v] ?? {} } as never) })}
                        {sel('jurisdiction', t('Jurisdiction'), options.jurisdictions, { required: true })}
                        {txt('name', t('Name (English)'), { required: true })}{txt('name_ur', t('Name (Urdu)'), { urdu: true })}
                        {txt('code', t('Code'), { required: true, hint: t('Groups versions of the same rule across amendments, e.g. stamp-duty') })}{txt('sort_order', t('Order'), { type: 'number' })}
                        {kind === 'court_fee' && <>{sel('category', t('Case category'), options.feeCategories, { required: true })}{sel('court_type', t('Court'), options.courtTypes, { required: true })}</>}
                        {kind === 'limitation' && sel('category', t('Applies to'), [{ value: 'suit', label: t('Suit') }, { value: 'appeal', label: t('Appeal') }, { value: 'revision', label: t('Revision') }, { value: 'review', label: t('Review') }, { value: 'application', label: t('Application') }, { value: 'family', label: t('Family') }], { placeholder: t('Choose…') })}
                    </>)}
                    <ConfigEditor kind={kind} config={(d.config as Data) ?? {}} onChange={(c) => set('config', c)} errors={form.errors as Record<string, string>} options={options} />
                    {grid(<>{txt('legal_provision', t('Legal provision'), { hint: t('e.g. Court Fees Act 1870, s. 7') })}{txt('schedule_reference', t('Schedule / article'))}{txt('effective_from', t('In force from'), { type: 'date' })}{txt('effective_to', t('In force until'), { type: 'date', hint: t('Leave empty while in force. Add a new version for an amendment.') })}{txt('source_url', t('Source URL'), { type: 'url' })}</>)}
                    {grid(<>{area('notes', t('Notes (English)'))}{area('notes_ur', t('Notes (Urdu)'), { urdu: true })}</>)}
                </>
            );
        },
    };

    return (
        <Modal open onClose={onClose} size="xl" title={row?.id ? t('Edit') : t('Add')} description={row?.id && row.workflow && (row.workflow as { status: string }).status === 'published' ? t('This item is published. Changes by a non-reviewer send it back for review.') : t('New items start as drafts.')}
            footer={<><Button variant="ghost" onClick={onClose}>{t('Cancel')}</Button><Button loading={form.processing} icon={<Save className="size-4" />} onClick={submit}>{t('Save')}</Button></>}>
            <div className="max-h-[68vh] space-y-5 overflow-y-auto pe-1">
                {body[type]()}
                <div className="grid gap-4 border-t border-navy-100 pt-4 sm:grid-cols-2 dark:border-navy-800">
                    <Textarea label={t('Source reference')} rows={2} value={String(d.source_reference ?? '')} onChange={(e) => set('source_reference', e.target.value)} error={err('source_reference')} hint={t('Gazette, notification, Finance Act or official text this is based on.')} />
                    <Input label={t('Review due on')} type="date" value={String(d.review_due_on ?? '')} onChange={(e) => set('review_due_on', e.target.value)} error={err('review_due_on')} hint={t('After this date the item is flagged as outdated.')} />
                </div>
                <Input label={t('Change note')} value={String(d.note ?? '')} maxLength={1000} onChange={(e) => set('note', e.target.value)} hint={t('Saved in the history, e.g. “Updated for Finance Act 2026”.')} />
                {errorList.length > 0 && <Alert tone="danger" title={t('Please fix these fields')}><ul className="list-disc ps-4">{errorList.slice(0, 8).map(([k, v]) => <li key={k}>{v}</li>)}</ul></Alert>}
            </div>
        </Modal>
    );
}

type SubField = { key: string; label: string; type?: 'text' | 'textarea' | 'checkbox' | 'select' | 'number'; required?: boolean; urdu?: boolean; options?: Option[] };

function ListEditor({ label, items, onChange, fields, addLabel, hint, errors, errorKey }: { label: string; items: Data[]; onChange: (v: Data[]) => void; fields: SubField[]; addLabel: string; hint?: string; errors: Record<string, string>; errorKey: string }) {
    const t = useT();
    const update = (i: number, k: string, v: unknown) => onChange(items.map((it, j) => (j === i ? { ...it, [k]: v } : it)));
    return (
        <div className="space-y-2">
            <div className="flex items-center justify-between"><p className="text-sm font-medium">{label}</p><Button size="sm" variant="secondary" icon={<Plus className="size-3.5" />} onClick={() => onChange([...items, Object.fromEntries(fields.map((f) => [f.key, f.type === 'checkbox' ? false : '']))])}>{addLabel}</Button></div>
            {hint && <p className="text-xs text-navy-500">{hint}</p>}
            {items.map((item, i) => (
                <div key={i} className="space-y-3 rounded-lg border border-navy-100 p-3 dark:border-navy-800">
                    <div className="flex justify-between text-xs text-navy-500"><span>#{i + 1}</span><button type="button" className="inline-flex items-center gap-1 text-red-600" onClick={() => onChange(items.filter((_, j) => j !== i))}><Trash2 className="size-3.5" />{t('Remove')}</button></div>
                    <div className="grid gap-3 sm:grid-cols-2">
                        {fields.map((f) => {
                            const error = errors[`${errorKey}.${i}.${f.key}`];
                            const value = item[f.key];
                            const urdu = f.urdu ? { dir: 'rtl' as const, lang: 'ur', className: 'font-urdu' } : {};
                            if (f.type === 'checkbox') return <Checkbox key={f.key} label={f.label} checked={!!value} onChange={(e) => update(i, f.key, e.target.checked)} />;
                            if (f.type === 'select') return <Select key={f.key} label={f.label} options={(f.options ?? []).map((o) => ({ value: String(o.value), label: o.label }))} value={String(value ?? '')} placeholder={t('None')} onChange={(e) => update(i, f.key, e.target.value || null)} error={error} />;
                            if (f.type === 'textarea') return <Textarea key={f.key} label={f.label} required={f.required} rows={4} value={String(value ?? '')} onChange={(e) => update(i, f.key, e.target.value)} error={error} {...urdu} />;
                            return <Input key={f.key} label={f.label} required={f.required} type={f.type === 'number' ? 'number' : 'text'} value={String(value ?? '')} onChange={(e) => update(i, f.key, e.target.value)} error={error} {...urdu} />;
                        })}
                    </div>
                </div>
            ))}
        </div>
    );
}

const num = (v: unknown) => (v === null || v === undefined ? '' : String(v));
const toNum = (v: string) => (v === '' ? null : v);

/** Formula / period editor for a calculator rule's `config` (see App\Services\LegalTools\RuleFormula). */
function ConfigEditor({ kind, config, onChange, errors, options }: { kind: string; config: Data; onChange: (c: Data) => void; errors: Record<string, string>; options: EditorOptions }) {
    const t = useT();
    const set = (k: string, v: unknown) => onChange({ ...config, [k]: v });
    const e = (k: string) => errors[`config.${k}`];
    const field = (k: string, label: string, extra: { hint?: string; step?: string } = {}) => <Input label={label} type="number" step={extra.step ?? 'any'} value={num(config[k])} onChange={(ev) => set(k, toNum(ev.target.value))} error={e(k)} hint={extra.hint} />;
    const box = (children: ReactNode, title: string) => <fieldset className="space-y-4 rounded-lg bg-navy-50/60 p-4 dark:bg-navy-800/40"><legend className="text-xs font-semibold uppercase tracking-wide text-gold-700 dark:text-gold-400">{title}</legend>{children}</fieldset>;

    if (kind === 'land_standard') return box(<div className="grid gap-4 sm:grid-cols-2">{field('marla_sqft', t('Square feet in 1 Marla'))}{field('kanal_marla', t('Marla in 1 Kanal'), { step: '1' })}</div>, t('Measurement'));
    if (kind === 'limitation' || kind === 'notice_period') {
        return box(
            <>
                <div className="grid gap-4 sm:grid-cols-2">
                    {field('period', t('Period'), { step: '1' })}
                    <Select label={t('Unit')} options={(kind === 'limitation' ? ['days', 'months', 'years'] : ['days', 'months']).map((u) => ({ value: u, label: t(u.charAt(0).toUpperCase() + u.slice(1)) }))} value={String(config.unit ?? 'days')} onChange={(ev) => set('unit', ev.target.value)} error={e('unit')} />
                </div>
                {kind === 'limitation' ? (
                    <>
                        <div className="grid gap-4 sm:grid-cols-2">
                            <Textarea label={t('Time runs from (English)')} rows={2} value={String(config.starts_from ?? '')} onChange={(ev) => set('starts_from', ev.target.value)} error={e('starts_from')} />
                            <Textarea label={t('Time runs from (Urdu)')} rows={2} dir="rtl" lang="ur" className="font-urdu" value={String(config.starts_from_ur ?? '')} onChange={(ev) => set('starts_from_ur', ev.target.value)} />
                        </div>
                        <Checkbox label={t('Delay can be condoned under s. 5 (appeals and applications)')} checked={!!config.condonable} onChange={(ev) => set('condonable', ev.target.checked)} />
                    </>
                ) : <Textarea label={t('What the notice is for')} rows={2} value={String(config.basis ?? '')} onChange={(ev) => set('basis', ev.target.value)} error={e('basis')} />}
            </>, t('Period'));
    }

    const type = String(config.type ?? 'manual');
    const slabs = (config.slabs as Data[] | undefined) ?? [];
    const multi = (k: 'property_types' | 'area_types', values: string[], label: string) => {
        const selected = (config[k] as string[] | undefined) ?? [];
        return <div><p className="mb-1 text-sm font-medium">{label}</p><div className="flex flex-wrap gap-3">{values.map((v) => <Checkbox key={v} label={v.replace('_', ' ')} checked={selected.includes(v)} onChange={(ev) => set(k, ev.target.checked ? [...selected, v] : selected.filter((s) => s !== v))} />)}</div><p className="mt-1 text-xs text-navy-500">{t('None ticked = applies to all.')}</p></div>;
    };

    return box(
        <>
            <div className="grid gap-4 sm:grid-cols-3">
                <Select label={t('Formula')} options={[{ value: 'percentage', label: t('Percentage of value') }, { value: 'slabs', label: t('Slabs') }, { value: 'fixed', label: t('Fixed amount') }, { value: 'manual', label: t('Manual (cannot be calculated)') }]} value={type} onChange={(ev) => set('type', ev.target.value)} error={e('type')} />
                <Select label={t('Rounding')} options={[{ value: 'nearest', label: t('Nearest rupee') }, { value: 'ceil', label: t('Round up') }, { value: 'none', label: t('No rounding') }]} value={String(config.rounding ?? 'nearest')} onChange={(ev) => set('rounding', ev.target.value)} />
            </div>
            {type === 'fixed' && field('amount', t('Amount (Rs)'))}
            {type === 'percentage' && <div className="grid gap-4 sm:grid-cols-2 lg:grid-cols-4">{field('rate', t('Rate %'))}{kind === 'property_transfer' && <>{field('filer_rate', t('Filer rate %'))}{field('non_filer_rate', t('Non-filer rate %'))}{field('late_filer_rate', t('Late filer rate %'))}</>}</div>}
            {type === 'slabs' && (
                <div className="space-y-2">
                    <p className="text-xs text-navy-500">{t('Fee = base + rate% of the value above “from” + fee per step for every step (or part) above “from”. Leave “to” empty for the top slab.')}</p>
                    <div className="overflow-x-auto"><table className="w-full text-sm"><thead><tr className="text-xs text-navy-500">{[t('From'), t('To'), t('Base Rs'), t('Rate %'), t('Step Rs'), t('Fee per step'), ''].map((h, i) => <th key={i} className="px-1 py-1 text-start font-medium">{h}</th>)}</tr></thead>
                        <tbody>{slabs.map((s, i) => (
                            <tr key={i}>{['from', 'to', 'base', 'rate', 'per', 'per_amount'].map((k) => <td key={k} className="px-1 py-1"><input type="number" step="any" aria-label={k} value={num(s[k])} onChange={(ev) => set('slabs', slabs.map((x, j) => (j === i ? { ...x, [k]: toNum(ev.target.value) } : x)))} className="w-full min-w-20 rounded-md border-0 px-2 py-1 text-sm ring-1 ring-navy-300 dark:bg-navy-900 dark:ring-navy-700" /></td>)}
                                <td><button type="button" aria-label={t('Remove')} onClick={() => set('slabs', slabs.filter((_, j) => j !== i))} className="p-1 text-red-600"><Trash2 className="size-4" /></button></td></tr>
                        ))}</tbody></table></div>
                    <Button size="sm" variant="secondary" icon={<Plus className="size-3.5" />} onClick={() => set('slabs', [...slabs, { from: slabs.length ? (slabs[slabs.length - 1].to ?? null) : 0, to: null, base: null, rate: null, per: null, per_amount: null }])}>{t('Add slab')}</Button>
                    {Object.entries(errors).filter(([k]) => k.startsWith('config.slabs')).slice(0, 3).map(([k, v]) => <p key={k} className="text-xs text-red-600">{v}</p>)}
                </div>
            )}
            {type !== 'manual' && type !== 'fixed' && <div className="grid gap-4 sm:grid-cols-2">{field('min', t('Minimum Rs'))}{field('max', t('Maximum / cap Rs'))}</div>}
            {kind === 'property_transfer' && (
                <>
                    <div className="grid gap-4 sm:grid-cols-2">
                        <Select label={t('Charged on')} options={[{ value: 'higher', label: t('Higher of declared and official value') }, { value: 'declared', label: t('Declared value') }, { value: 'official', label: t('Official valuation') }]} value={String(config.value_basis ?? 'higher')} onChange={(ev) => set('value_basis', ev.target.value)} />
                        <Select label={t('Paid by')} options={[{ value: 'buyer', label: t('Buyer') }, { value: 'seller', label: t('Seller') }]} value={String(config.payer ?? 'buyer')} onChange={(ev) => set('payer', ev.target.value)} />
                    </div>
                    {multi('property_types', options.propertyTypes, t('Property types'))}
                    {multi('area_types', options.areaTypes, t('Area types'))}
                </>
            )}
            {kind === 'court_fee' && <Textarea label={t('Exemptions (one per line)')} rows={2} value={((config.exemptions as string[] | undefined) ?? []).join('\n')} onChange={(ev) => set('exemptions', ev.target.value.split('\n').map((s) => s.trim()).filter(Boolean))} />}
        </>, t('Formula'));
}
