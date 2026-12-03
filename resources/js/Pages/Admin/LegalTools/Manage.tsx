import { Link, router } from '@inertiajs/react';
import { Archive, CheckCircle2, History, Pencil, Plus, Send, Trash2, Undo2 } from 'lucide-react';
import { useState } from 'react';
import { Button, Card, ConfirmAction, DataTable, Input, Modal, PageHeader, Select, Tabs } from '@/Components/ui';
import AppLayout from '@/Layouts/AppLayout';
import { cn } from '@/lib/cn';
import { formatDateTime } from '@/lib/format';
import { useLocale, useT } from '@/lib/i18n';
import type { Paginated } from '@/types';
import { Editor, type EditorOptions } from './editors';
import { HistoryModal, StatusPill, useTypeLabels, type ContentType } from './shared';

type Workflow = { status: string; status_label: string; outdated: boolean; review_due_on: string | null; updated_at: string | null; updated_by: string | null; reviewed_at: string | null; reviewed_by: string | null; published_at: string | null; published_by: string | null };
type Row = { id: number; label: string; workflow: Workflow; [key: string]: unknown };
type Props = { type: ContentType; rows: Paginated<Row>; filters: Record<string, string>; options: EditorOptions & { statuses: { value: string; label: string }[] }; canPublish: boolean; counts: Record<string, number> };
type Move = { ids: number[]; to: string; label: string } | null;

/** Admin → Legal Tools → one content type: list, filters, edit, status workflow, bulk actions, history. */
export default function ManageLegalContent({ type, rows, filters, options, canPublish, counts }: Props) {
    const t = useT();
    const { locale } = useLocale();
    const labels = useTypeLabels();
    const [editing, setEditing] = useState<Row | null | undefined>(undefined);
    const [history, setHistory] = useState<Row | null>(null);
    const [selected, setSelected] = useState<number[]>([]);
    const [move, setMove] = useState<Move>(null);
    const filter = (changes: Record<string, string | undefined>) => router.get(route('admin.legal-tools.index', type), Object.fromEntries(Object.entries({ ...filters, ...changes }).filter(([, v]) => v)), { preserveState: true, preserveScroll: true });
    const total = Object.values(counts).reduce((a, b) => a + Number(b), 0);

    /** Status moves the current user may make from a status (mirrors ContentWorkflow::TRANSITIONS). */
    const movesFrom = (status: string) => {
        const all: Record<string, { to: string; label: string; icon: React.ReactNode; publish: boolean }[]> = {
            draft: [{ to: 'under_review', label: t('Send for review'), icon: <Send className="size-3.5" />, publish: false }, { to: 'published', label: t('Publish'), icon: <CheckCircle2 className="size-3.5" />, publish: true }],
            under_review: [{ to: 'published', label: t('Approve & publish'), icon: <CheckCircle2 className="size-3.5" />, publish: true }, { to: 'draft', label: t('Return to draft'), icon: <Undo2 className="size-3.5" />, publish: true }],
            published: [{ to: 'under_review', label: t('Withdraw for review'), icon: <Undo2 className="size-3.5" />, publish: true }, { to: 'archived', label: t('Archive'), icon: <Archive className="size-3.5" />, publish: true }],
            archived: [{ to: 'draft', label: t('Restore to draft'), icon: <Undo2 className="size-3.5" />, publish: false }],
        };
        return (all[status] ?? []).filter((m) => canPublish || !m.publish);
    };
    const bulkMoves = canPublish
        ? [{ to: 'under_review', label: t('Send for review') }, { to: 'published', label: t('Publish') }, { to: 'archived', label: t('Archive') }]
        : [{ to: 'under_review', label: t('Send for review') }];

    const subtitle = (r: Row): string => {
        switch (type) {
            case 'rules': return [options.kinds.find((k) => k.value === r.kind)?.label, options.jurisdictions.find((j) => j.value === r.jurisdiction)?.label, r.legal_provision, r.effective_from && t('from :date', { date: String(r.effective_from) })].filter(Boolean).join(' · ');
            case 'sections': return `${r.act_label ?? ''}`;
            case 'terms': return [r.term_ur, options.termCategories.find((c) => c.value === r.category)?.label].filter(Boolean).join(' · ');
            case 'acts': return [r.short_title, r.year, t(':count sections', { count: Number(r.sections_count ?? 0) })].filter(Boolean).join(' · ');
            default: return [r.slug, r.category].filter(Boolean).join(' · ');
        }
    };

    return (
        <AppLayout title={labels[type]} area="admin" wide>
            <PageHeader title={labels[type]} description={t('Draft → under review → published → archived. Only published items reach lawyers and the calculators.')}
                breadcrumbs={[{ label: t('Legal Tools content'), href: route('admin.legal-tools.overview') }, { label: labels[type] }]}
                actions={<Button icon={<Plus className="size-4" />} onClick={() => setEditing(null)}>{t('Add')}</Button>} />
            <Tabs className="mb-4" active={type} tabs={(Object.keys(labels) as ContentType[]).map((k) => ({ key: k, label: labels[k], href: route('admin.legal-tools.index', k) }))} />

            <div className="mb-4 flex flex-wrap items-end gap-3">
                <div className="flex flex-wrap gap-1.5">
                    {[{ value: '', label: t('All') }, ...options.statuses].map((s) => (
                        <button key={s.value || 'all'} type="button" onClick={() => filter({ status: s.value || undefined })}
                            className={cn('rounded-full px-3 py-1 text-sm ring-1 ring-inset ring-navy-200 dark:ring-navy-700', (filters.status ?? '') === s.value && 'bg-navy-900 text-white dark:bg-gold-500 dark:text-navy-950')}>
                            {s.label} <span className="tabular-nums opacity-70">{s.value ? (counts[s.value] ?? 0) : total}</span>
                        </button>
                    ))}
                    <button type="button" onClick={() => filter({ outdated: filters.outdated ? undefined : '1' })} className={cn('rounded-full px-3 py-1 text-sm ring-1 ring-inset ring-navy-200 dark:ring-navy-700', filters.outdated && 'bg-red-700 text-white')}>{t('Review due')}</button>
                </div>
                <div className="ms-auto flex flex-wrap gap-2">
                    {type === 'rules' && <>
                        <Select wrapperClassName="w-52" aria-label={t('Rule type')} options={options.kinds.map((o) => ({ value: String(o.value), label: o.label }))} value={filters.kind ?? ''} placeholder={t('All rule types')} onChange={(e) => filter({ kind: e.target.value || undefined })} />
                        <Select wrapperClassName="w-48" aria-label={t('Jurisdiction')} options={options.jurisdictions.map((o) => ({ value: String(o.value), label: o.label }))} value={filters.jurisdiction ?? ''} placeholder={t('All jurisdictions')} onChange={(e) => filter({ jurisdiction: e.target.value || undefined })} />
                    </>}
                    {type === 'sections' && <Select wrapperClassName="w-56" aria-label={t('Statute')} options={options.acts.map((o) => ({ value: String(o.value), label: o.label }))} value={filters.act ?? ''} placeholder={t('All statutes')} onChange={(e) => filter({ act: e.target.value || undefined })} />}
                    {(type === 'terms' || type === 'acts' || type === 'guides') && <Select wrapperClassName="w-48" aria-label={t('Category')} options={(type === 'terms' ? options.termCategories : type === 'acts' ? options.actCategories : options.guideCategories).map((o) => ({ value: String(o.value), label: o.label }))} value={filters.category ?? ''} placeholder={t('All categories')} onChange={(e) => filter({ category: e.target.value || undefined })} />}
                </div>
            </div>

            {selected.length > 0 && (
                <div className="sticky top-2 z-10 mb-3 flex flex-wrap items-center gap-2 rounded-card bg-navy-900 px-4 py-2.5 text-sm text-white shadow-card">
                    <span className="font-semibold">{t(':count selected', { count: selected.length })}</span>
                    {bulkMoves.map((m) => <Button key={m.to} size="sm" variant="secondary" onClick={() => setMove({ ids: selected, to: m.to, label: m.label })}>{m.label}</Button>)}
                    <button type="button" className="ms-auto text-xs underline" onClick={() => setSelected([])}>{t('Clear selection')}</button>
                </div>
            )}

            <Card>
                <DataTable rows={rows} filters={filters} searchPlaceholder={t('Search')} empty={t('Nothing here yet.')}
                    columns={[
                        { key: 'select', label: <input type="checkbox" aria-label={t('Select all')} checked={rows.data.length > 0 && rows.data.every((r) => selected.includes(r.id))} onChange={(e) => setSelected(e.target.checked ? rows.data.map((r) => r.id) : [])} />, render: (r) => <input type="checkbox" aria-label={t('Select')} checked={selected.includes(r.id)} onChange={(e) => setSelected(e.target.checked ? [...selected, r.id] : selected.filter((s) => s !== r.id))} /> },
                        { key: 'label', label: t('Item'), render: (r) => <div className="max-w-xl"><p className="font-medium">{r.label}</p><p className="text-xs text-navy-500">{subtitle(r)}</p></div> },
                        { key: 'status', label: t('Status'), render: (r) => <StatusPill status={r.workflow.status} label={r.workflow.status_label} outdated={r.workflow.outdated} /> },
                        { key: 'updated', label: t('Last change'), hideOnMobile: true, render: (r) => <div className="text-xs text-navy-500"><p>{formatDateTime(r.workflow.updated_at, locale)}{r.workflow.updated_by ? ` · ${r.workflow.updated_by}` : ''}</p>{r.workflow.published_by && <p>{t('Published by :name', { name: r.workflow.published_by })}</p>}</div> },
                        { key: 'actions', label: '', render: (r) => (
                            <div className="flex flex-wrap justify-end gap-1">
                                {movesFrom(r.workflow.status).map((m) => <Button key={m.to} size="sm" variant="ghost" icon={m.icon} onClick={() => setMove({ ids: [r.id], to: m.to, label: m.label })}>{m.label}</Button>)}
                                <Button size="sm" variant="ghost" icon={<Pencil className="size-3.5" />} onClick={() => setEditing(r)}>{t('Edit')}</Button>
                                <Button size="sm" variant="ghost" icon={<History className="size-3.5" />} onClick={() => setHistory(r)} aria-label={t('History')} />
                                {canPublish && r.workflow.status !== 'published' && <ConfirmAction trigger={(open) => <Button size="sm" variant="ghost" icon={<Trash2 className="size-3.5 text-red-600" />} onClick={open} aria-label={t('Delete')} />} title={t('Delete “:label”?', { label: r.label })} description={t('This cannot be undone. The history keeps a record that it was deleted.')} href={route('admin.legal-tools.destroy', [type, r.id])} method="delete" confirmLabel={t('Delete')} />}
                            </div>
                        ) },
                    ]} />
            </Card>
            {type === 'sections' && <p className="mt-3 text-xs text-navy-500">{t('Sections show to lawyers only when the statute is also published.')} <Link href={route('admin.legal-tools.index', 'acts')} className="underline">{t('Statutes')}</Link></p>}

            {editing !== undefined && <Editor type={type} row={editing} options={options} onClose={() => setEditing(undefined)} />}
            <HistoryModal type={type} id={history?.id ?? null} title={history?.label ?? ''} onClose={() => setHistory(null)} />
            <MoveModal move={move} type={type} onClose={() => setMove(null)} onDone={() => { setMove(null); setSelected([]); }} />
        </AppLayout>
    );
}

function MoveModal({ move, type, onClose, onDone }: { move: Move; type: ContentType; onClose: () => void; onDone: () => void }) {
    const t = useT();
    const [note, setNote] = useState('');
    const [busy, setBusy] = useState(false);
    const [error, setError] = useState<string | null>(null);
    if (!move) return null;
    const needsNote = move.to === 'draft';
    const submit = () => {
        const options = { preserveScroll: true, onStart: () => setBusy(true), onFinish: () => setBusy(false), onError: (e: Record<string, string>) => setError(Object.values(e)[0] ?? null), onSuccess: () => { setNote(''); setError(null); onDone(); } };
        if (move.ids.length === 1) router.post(route('admin.legal-tools.status', [type, move.ids[0]]), { to: move.to, note }, options);
        else router.post(route('admin.legal-tools.bulk', type), { ids: move.ids, to: move.to, note }, options);
    };
    return (
        <Modal open onClose={onClose} title={move.label} description={move.ids.length > 1 ? t(':count items', { count: move.ids.length }) : undefined}
            footer={<><Button variant="ghost" onClick={onClose}>{t('Cancel')}</Button><Button loading={busy} onClick={submit}>{move.label}</Button></>}>
            {move.to === 'published' && <p className="mb-3 text-sm text-navy-600 dark:text-navy-300">{t('Publishing confirms a legal professional has checked this against the current law and its source. It goes live for every lawyer immediately.')}</p>}
            <Input label={needsNote ? t('What needs to change?') : t('Note (optional)')} required={needsNote} value={note} maxLength={1000} onChange={(e) => setNote(e.target.value)} error={error ?? undefined} />
        </Modal>
    );
}
