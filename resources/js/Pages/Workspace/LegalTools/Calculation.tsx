import { router, useForm } from '@inertiajs/react';
import { Copy, FileDown, Pencil, Printer, RefreshCw, Save, Trash2 } from 'lucide-react';
import { useState } from 'react';
import { printResult } from '@/Components/legal-tools/actions';
import { ToolResultView } from '@/Components/legal-tools/ToolResult';
import type { InputLine, Inputs, ToolResult, ToolSummary } from '@/Components/legal-tools/types';
import { Button, Card, CardBody, CardHeader, ConfirmAction, Input, LinkButton, PageHeader } from '@/Components/ui';
import AppLayout from '@/Layouts/AppLayout';
import { formatDateTime } from '@/lib/format';
import { useLocale, useT } from '@/lib/i18n';
import { PdfModal } from './Tool';
import { useSiteName } from '@/lib/brand';

type Props = {
    calculation: { id: number; tool: string; tool_name: string; title: string; reference: string | null; status: string; inputs: Inputs; input_summary: InputLine[]; result: ToolResult; created_at: string; updated_at: string };
    tool: ToolSummary;
};

/** One saved calculation (Workspace\LegalTools\SavedCalculationController@show). */
export default function CalculationPage({ calculation, tool }: Props) {
    const t = useT();
    const siteName = useSiteName();
    const { locale } = useLocale();
    const [renaming, setRenaming] = useState(false);
    const [pdfOpen, setPdfOpen] = useState(false);
    const form = useForm({ title: calculation.title, reference: calculation.reference ?? '' });

    return (
        <AppLayout title={calculation.title} wide>
            <PageHeader title={calculation.title}
                description={`${tool.name} · ${t('Saved :date', { date: formatDateTime(calculation.updated_at, locale) })}${calculation.reference ? ` · ${calculation.reference}` : ''}`}
                breadcrumbs={[{ label: t('Legal Tools'), href: route('legal-tools.index') }, { label: t('Saved calculations'), href: route('legal-tools.calculations.index') }, { label: calculation.title }]}
                actions={
                    <div className="no-print flex flex-wrap gap-2">
                        <LinkButton variant="secondary" size="sm" href={route('legal-tools.show', { tool: tool.key, calculation: calculation.id })} icon={<Pencil className="size-4" />}>{t('Edit inputs')}</LinkButton>
                        <Button variant="secondary" size="sm" icon={<RefreshCw className="size-4" />} onClick={() => router.put(route('legal-tools.calculations.update', calculation.id), { title: calculation.title, reference: calculation.reference, recalculate: true }, { preserveScroll: true })}>{t('Recalculate')}</Button>
                        <Button variant="secondary" size="sm" icon={<Copy className="size-4" />} onClick={() => router.post(route('legal-tools.calculations.duplicate', calculation.id))}>{t('Duplicate')}</Button>
                        <Button variant="secondary" size="sm" icon={<Printer className="size-4" />} onClick={printResult}>{t('Print')}</Button>
                        <Button size="sm" icon={<FileDown className="size-4" />} onClick={() => setPdfOpen(true)}>{t('PDF')}</Button>
                        <ConfirmAction trigger={(open) => <Button variant="danger" size="sm" icon={<Trash2 className="size-4" />} onClick={open}>{t('Delete')}</Button>} title={t('Delete this calculation?')} description={t('This cannot be undone.')} href={route('legal-tools.calculations.destroy', calculation.id)} method="delete" confirmLabel={t('Delete')} />
                    </div>
                } />

            <div className="grid items-start gap-6 xl:grid-cols-[minmax(0,1fr)_20rem]">
                <div className="print-target">
                    <div className="mb-4 hidden print:block"><p className="font-serif text-2xl font-semibold">{siteName} · {calculation.title}</p><p className="text-xs text-navy-500">{tool.name}</p></div>
                    <ToolResultView result={calculation.result} inputs={calculation.input_summary} />
                </div>
                <aside className="no-print space-y-4">
                    <Card>
                        <CardHeader title={t('Details')} actions={!renaming && <button type="button" onClick={() => setRenaming(true)} className="text-xs underline">{t('Rename')}</button>} />
                        <CardBody>
                            {renaming ? (
                                <form className="space-y-3" onSubmit={(e) => { e.preventDefault(); form.put(route('legal-tools.calculations.update', calculation.id), { preserveScroll: true, onSuccess: () => setRenaming(false) }); }}>
                                    <Input label={t('Title')} required value={form.data.title} maxLength={160} onChange={(e) => form.setData('title', e.target.value)} error={form.errors.title} />
                                    <Input label={t('Matter / client reference')} value={form.data.reference} maxLength={255} onChange={(e) => form.setData('reference', e.target.value)} error={form.errors.reference} />
                                    <div className="flex gap-2"><Button type="submit" size="sm" loading={form.processing} icon={<Save className="size-4" />}>{t('Save')}</Button><Button size="sm" variant="ghost" onClick={() => setRenaming(false)}>{t('Cancel')}</Button></div>
                                </form>
                            ) : (
                                <dl className="space-y-2 text-sm">
                                    <div><dt className="text-xs text-navy-500">{t('Tool')}</dt><dd>{tool.name}</dd></div>
                                    <div><dt className="text-xs text-navy-500">{t('Reference')}</dt><dd>{calculation.reference || '—'}</dd></div>
                                    <div><dt className="text-xs text-navy-500">{t('Created')}</dt><dd>{formatDateTime(calculation.created_at, locale)}</dd></div>
                                    <div><dt className="text-xs text-navy-500">{t('Last updated')}</dt><dd>{formatDateTime(calculation.updated_at, locale)}</dd></div>
                                </dl>
                            )}
                        </CardBody>
                    </Card>
                    <p className="text-xs leading-relaxed text-navy-500">{t('The result is kept as it was when saved. Choose Recalculate to apply the rules in force today.')}</p>
                </aside>
            </div>
            <PdfModal open={pdfOpen} onClose={() => setPdfOpen(false)} onConfirm={(personal) => {
                window.open(route('legal-tools.calculations.pdf', { calculation: calculation.id, include_personal: personal ? 1 : undefined }), '_blank', 'noopener');
                setPdfOpen(false);
            }} />
        </AppLayout>
    );
}
