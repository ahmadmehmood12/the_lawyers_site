import { Link, router } from '@inertiajs/react';
import { ArrowLeft, BookOpen, Calculator, Copy, FileDown, Printer, RotateCcw, Save } from 'lucide-react';
import { useEffect, useRef, useState } from 'react';
import { openPdf, printResult } from '@/Components/legal-tools/actions';
import { ToolForm } from '@/Components/legal-tools/ToolForm';
import { ToolIcon } from '@/Components/legal-tools/ToolIcon';
import { ToolResultView } from '@/Components/legal-tools/ToolResult';
import type { InputLine, Inputs, ToolResult, ToolSchema, ToolSummary } from '@/Components/legal-tools/types';
import { Alert, Badge, Button, Card, CardBody, CardHeader, Checkbox, Input, Modal, PageHeader } from '@/Components/ui';
import AppLayout from '@/Layouts/AppLayout';
import { formatDate } from '@/lib/format';
import { postJson } from '@/lib/http';
import { useLocale, useT } from '@/lib/i18n';
import { useSiteName } from '@/lib/brand';

type Props = {
    tool: ToolSchema;
    editing: { id: number; title: string; reference: string | null; inputs: Inputs } | null;
    guide: { slug: string; title: string; summary: string } | null;
    saved: { id: number; title: string; status: string; updated_at: string }[];
    related: ToolSummary[];
};
type Response = { result?: ToolResult; inputs?: Inputs; input_summary?: InputLine[]; message?: string; errors?: Record<string, string[]> };

/** One calculator (Workspace\LegalTools\LegalToolController@show). The server calculates; this page collects inputs and shows the result. */
export default function LegalToolPage({ tool, editing, guide, saved, related }: Props) {
    const t = useT();
    const siteName = useSiteName();
    const { locale } = useLocale();
    const [values, setValues] = useState<Inputs>(() => ({ ...tool.defaults, ...(editing?.inputs ?? {}) }));
    const [errors, setErrors] = useState<Record<string, string>>({});
    const [result, setResult] = useState<{ result: ToolResult; inputs: Inputs; summary: InputLine[] } | null>(null);
    const [stale, setStale] = useState(false);
    const [busy, setBusy] = useState(false);
    const [failure, setFailure] = useState<string | null>(null);
    const [saveOpen, setSaveOpen] = useState(false);
    const [pdfOpen, setPdfOpen] = useState(false);
    const resultRef = useRef<HTMLDivElement>(null);
    const first = useRef(true);

    useEffect(() => {
        if (first.current) { first.current = false; return; }
        if (result) setStale(true);
        // eslint-disable-next-line react-hooks/exhaustive-deps
    }, [values]);

    useEffect(() => {
        if (editing) void calculate(false);
        // eslint-disable-next-line react-hooks/exhaustive-deps
    }, []);

    async function calculate(scroll = true) {
        setBusy(true);
        setFailure(null);
        const response = await postJson<Response>(route('legal-tools.calculate', tool.key), { inputs: values }).catch(() => null);
        setBusy(false);
        if (!response) { setFailure(t('Could not reach the server. Check your connection and try again.')); return; }
        if (response.status === 422) {
            setErrors(Object.fromEntries(Object.entries(response.data.errors ?? {}).map(([k, v]) => [k, v[0]])));
            setFailure(response.data.message ?? t('Please check the highlighted fields.'));
            return;
        }
        if (!response.ok || !response.data.result) { setFailure(response.data.message ?? t('The calculation failed. Please try again.')); return; }
        setErrors({});
        setStale(false);
        setResult({ result: response.data.result, inputs: response.data.inputs ?? values, summary: response.data.input_summary ?? [] });
        if (scroll) requestAnimationFrame(() => resultRef.current?.scrollIntoView({ behavior: 'smooth', block: 'start' }));
    }

    const reset = () => { setValues({ ...tool.defaults }); setResult(null); setErrors({}); setFailure(null); };

    return (
        <AppLayout title={tool.name} wide>
            <PageHeader title={<span className="inline-flex items-center gap-3"><span className="grid size-10 place-items-center rounded-xl bg-gold-50 text-gold-700 dark:bg-gold-500/10 dark:text-gold-300"><ToolIcon name={tool.icon} /></span>{tool.name}</span>}
                description={tool.description}
                breadcrumbs={[{ label: t('Legal Tools'), href: route('legal-tools.index') }, { label: tool.name }]}
                actions={editing ? <Badge tone="gold">{t('Editing: :title', { title: editing.title })}</Badge> : undefined} />

            <div className="grid items-start gap-6 xl:grid-cols-[minmax(0,1fr)_21rem]">
                <div className="space-y-6">
                    <Card>
                        <CardBody className="py-5">
                            <form onSubmit={(e) => { e.preventDefault(); void calculate(); }} noValidate>
                                <ToolForm fields={tool.fields} values={values} onChange={setValues} errors={errors} />
                                {failure && <Alert tone="danger" className="mt-5">{failure}</Alert>}
                                <div className="mt-6 flex flex-wrap items-center gap-2 border-t border-navy-100 pt-5 dark:border-navy-800">
                                    <Button type="submit" loading={busy} icon={<Calculator className="size-4" />}>{t('Calculate')}</Button>
                                    <Button variant="ghost" icon={<RotateCcw className="size-4" />} onClick={reset}>{t('Reset')}</Button>
                                    {stale && <span className="text-xs font-medium text-amber-700 dark:text-amber-300">{t('Inputs changed. Calculate again to update the result.')}</span>}
                                </div>
                            </form>
                        </CardBody>
                    </Card>

                    {result && (
                        <div ref={resultRef} className="scroll-mt-20 space-y-4">
                            <div className="no-print flex flex-wrap items-center justify-between gap-2">
                                <h2 className="font-serif text-xl font-semibold">{t('Result')}</h2>
                                <div className="flex flex-wrap gap-2">
                                    <Button variant="secondary" size="sm" icon={<Printer className="size-4" />} onClick={printResult}>{t('Print')}</Button>
                                    <Button variant="secondary" size="sm" icon={<FileDown className="size-4" />} onClick={() => setPdfOpen(true)}>{t('PDF')}</Button>
                                    {editing ? (
                                        <>
                                            <Button size="sm" icon={<Save className="size-4" />} onClick={() => router.put(route('legal-tools.calculations.update', editing.id), { title: editing.title, reference: editing.reference, inputs: values as never })}>{t('Update saved calculation')}</Button>
                                            <Button variant="secondary" size="sm" icon={<Copy className="size-4" />} onClick={() => setSaveOpen(true)}>{t('Save as new')}</Button>
                                        </>
                                    ) : <Button size="sm" icon={<Save className="size-4" />} onClick={() => setSaveOpen(true)}>{t('Save')}</Button>}
                                </div>
                            </div>
                            <div className="print-target">
                                <div className="mb-4 hidden print:block">
                                    <p className="font-serif text-2xl font-semibold">{siteName} · {tool.name}</p>
                                    <p className="text-xs text-navy-500">{formatDate(new Date().toISOString(), locale)}</p>
                                </div>
                                <ToolResultView result={result.result} inputs={result.summary} />
                            </div>
                        </div>
                    )}
                </div>

                <aside className="space-y-6">
                    {tool.about.length > 0 && (
                        <Card>
                            <CardHeader title={t('About this tool')} />
                            <ul className="list-disc space-y-2 px-5 py-4 ps-9 text-sm leading-relaxed text-navy-700 dark:text-navy-300">{tool.about.map((a, i) => <li key={i}>{a}</li>)}</ul>
                        </Card>
                    )}
                    {guide && (
                        <Link href={route('legal-tools.guides.show', guide.slug)} className="block rounded-card border border-navy-100 bg-white p-5 transition hover:border-navy-300 dark:border-navy-800 dark:bg-navy-900">
                            <span className="inline-flex items-center gap-2 text-xs font-semibold uppercase tracking-wide text-gold-700 dark:text-gold-400"><BookOpen className="size-4" />{t('Practice guide')}</span>
                            <span className="mt-1 block font-semibold">{guide.title}</span>
                            <span className="mt-1 block text-sm text-navy-600 dark:text-navy-300">{guide.summary}</span>
                        </Link>
                    )}
                    <Card>
                        <CardHeader title={t('Your saved calculations')} actions={<Link href={route('legal-tools.calculations.index', { tool: tool.key })} className="text-xs underline">{t('All')}</Link>} />
                        {saved.length === 0 ? <p className="px-5 py-4 text-sm text-navy-500">{t('Save a result to find it here later. Saved calculations are visible only to you.')}</p> : (
                            <ul className="divide-y divide-navy-100 dark:divide-navy-800">
                                {saved.map((c) => (
                                    <li key={c.id}><Link href={route('legal-tools.calculations.show', c.id)} className="block px-5 py-2.5 hover:bg-navy-50 dark:hover:bg-navy-800"><span className="block truncate text-sm font-medium">{c.title}</span><span className="text-xs text-navy-500">{formatDate(c.updated_at, locale)}</span></Link></li>
                                ))}
                            </ul>
                        )}
                    </Card>
                    {related.length > 0 && (
                        <Card>
                            <CardHeader title={t('Related tools')} />
                            <ul className="divide-y divide-navy-100 dark:divide-navy-800">
                                {related.map((r) => <li key={r.key}><Link href={route('legal-tools.show', r.key)} className="flex items-center gap-3 px-5 py-2.5 text-sm hover:bg-navy-50 dark:hover:bg-navy-800"><ToolIcon name={r.icon} className="size-4 text-navy-400" />{r.name}</Link></li>)}
                            </ul>
                        </Card>
                    )}
                    <p className="text-xs leading-relaxed text-navy-500">{tool.disclaimer}</p>
                    <Link href={route('legal-tools.index')} className="inline-flex items-center gap-1 text-sm text-navy-600 underline"><ArrowLeft className="size-4 rtl:rotate-180" />{t('All legal tools')}</Link>
                </aside>
            </div>

            <SaveModal open={saveOpen} onClose={() => setSaveOpen(false)} toolKey={tool.key} toolName={tool.name} inputs={values} />
            <PdfModal open={pdfOpen} onClose={() => setPdfOpen(false)} onConfirm={async (personal) => {
                const ok = await openPdf(route('legal-tools.pdf', tool.key), { inputs: values, include_personal: personal });
                if (!ok) setFailure(t('The PDF could not be created. Calculate again and retry.'));
                setPdfOpen(false);
            }} />
        </AppLayout>
    );
}

function SaveModal({ open, onClose, toolKey, toolName, inputs }: { open: boolean; onClose: () => void; toolKey: string; toolName: string; inputs: Inputs }) {
    const t = useT();
    const [title, setTitle] = useState(toolName);
    const [reference, setReference] = useState('');
    const [errors, setErrors] = useState<Record<string, string>>({});
    const [processing, setProcessing] = useState(false);
    return (
        <Modal open={open} onClose={onClose} title={t('Save calculation')} description={t('Saved calculations are private to you and stored encrypted.')}
            footer={<><Button variant="ghost" onClick={onClose}>{t('Cancel')}</Button><Button loading={processing} icon={<Save className="size-4" />} onClick={() => router.post(route('legal-tools.calculations.store'), { tool: toolKey, title, reference, inputs: inputs as never }, {
                onStart: () => setProcessing(true), onFinish: () => setProcessing(false), onError: (e) => setErrors(e), onSuccess: onClose,
            })}>{t('Save')}</Button></>}>
            <div className="space-y-4">
                <Input label={t('Title')} required value={title} maxLength={160} onChange={(e) => setTitle(e.target.value)} error={errors.title} />
                <Input label={t('Matter / client reference')} value={reference} maxLength={255} onChange={(e) => setReference(e.target.value)} error={errors.reference} hint={t('Optional. Left out of PDFs unless you choose to include names and matter details.')} />
                {Object.keys(errors).some((k) => k.startsWith('inputs')) && <Alert tone="danger">{t('Some inputs are invalid. Calculate again and fix the highlighted fields.')}</Alert>}
            </div>
        </Modal>
    );
}

export function PdfModal({ open, onClose, onConfirm }: { open: boolean; onClose: () => void; onConfirm: (includePersonal: boolean) => void | Promise<void> }) {
    const t = useT();
    const siteName = useSiteName();
    const [personal, setPersonal] = useState(false);
    const [busy, setBusy] = useState(false);
    return (
        <Modal open={open} onClose={onClose} title={t('Download PDF')} description={t('A :site report with the inputs, result, calculation steps, rules applied and the disclaimer.', { site: siteName })}
            footer={<><Button variant="ghost" onClick={onClose}>{t('Cancel')}</Button><Button loading={busy} icon={<FileDown className="size-4" />} onClick={async () => { setBusy(true); await onConfirm(personal); setBusy(false); }}>{t('Create PDF')}</Button></>}>
            <Checkbox label={t('Include names, matter reference and my name')} checked={personal} onChange={(e) => setPersonal(e.target.checked)} />
            <p className="mt-2 text-xs text-navy-500">{t('Left unticked, personal details are withheld so the PDF can be shared safely.')}</p>
        </Modal>
    );
}
