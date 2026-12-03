import { Link, router } from '@inertiajs/react';
import { Calculator, FileText, Search } from 'lucide-react';
import { useState, type FormEvent } from 'react';
import { formatValue } from '@/Components/legal-tools/format';
import type { Format } from '@/Components/legal-tools/types';
import { Badge, Card, EmptyState, LinkButton, PageHeader, Pagination, Select } from '@/Components/ui';
import AppLayout from '@/Layouts/AppLayout';
import { formatDateTime } from '@/lib/format';
import { useLocale, useT } from '@/lib/i18n';
import type { Paginated } from '@/types';

type Row = { id: number; tool: string; tool_name: string; title: string; status: string; headline: { label: string; value: unknown; format: Format } | null; updated_at: string };

/** A member's saved calculations (Workspace\LegalTools\SavedCalculationController@index). Private to the member. */
export default function Calculations({ calculations, filters, tools }: { calculations: Paginated<Row>; filters: { tool: string | null; q: string | null }; tools: { value: string; label: string }[] }) {
    const t = useT();
    const { locale } = useLocale();
    const [q, setQ] = useState(filters.q ?? '');
    const apply = (next: Partial<typeof filters>) => router.get(route('legal-tools.calculations.index'), Object.fromEntries(Object.entries({ ...filters, q, ...next }).filter(([, v]) => v)), { preserveState: true, preserveScroll: true });
    const submit = (e: FormEvent) => { e.preventDefault(); apply({ q }); };

    return (
        <AppLayout title={t('Saved calculations')} wide>
            <PageHeader title={t('Saved calculations')} description={t('Only you can see these. Open one to view, edit, duplicate, print or download it.')}
                breadcrumbs={[{ label: t('Legal Tools'), href: route('legal-tools.index') }, { label: t('Saved calculations') }]}
                actions={<LinkButton href={route('legal-tools.index')} icon={<Calculator className="size-4" />}>{t('New calculation')}</LinkButton>} />
            <Card>
                <div className="flex flex-wrap items-end gap-3 border-b border-navy-100 p-4 dark:border-navy-800">
                    <form onSubmit={submit} className="relative min-w-60 flex-1">
                        <Search className="pointer-events-none absolute start-3 top-1/2 size-4 -translate-y-1/2 text-navy-400" />
                        <input value={q} onChange={(e) => setQ(e.target.value)} placeholder={t('Search by title…')} aria-label={t('Search by title')} className="w-full rounded-lg border-0 py-2 ps-9 text-sm ring-1 ring-navy-300 focus:ring-2 focus:ring-navy-600 dark:bg-navy-900 dark:ring-navy-700" />
                    </form>
                    <Select wrapperClassName="w-64" aria-label={t('Tool')} options={tools} value={filters.tool ?? ''} placeholder={t('All tools')} onChange={(e) => apply({ tool: e.target.value || null })} />
                </div>
                {calculations.data.length === 0 ? (
                    <EmptyState icon={<FileText className="size-5" />} title={t('No saved calculations')} description={t('Run any calculator and choose Save to keep the result here.')} action={<LinkButton href={route('legal-tools.index')} size="sm">{t('Open Legal Tools')}</LinkButton>} />
                ) : (
                    <ul className="divide-y divide-navy-100 dark:divide-navy-800">
                        {calculations.data.map((c) => (
                            <li key={c.id}>
                                <Link href={route('legal-tools.calculations.show', c.id)} className="flex flex-wrap items-center gap-x-4 gap-y-1 px-5 py-3.5 hover:bg-navy-50 dark:hover:bg-navy-800">
                                    <span className="min-w-0 flex-1">
                                        <span className="block truncate font-medium">{c.title}</span>
                                        <span className="text-xs text-navy-500">{c.tool_name} · {formatDateTime(c.updated_at, locale)}</span>
                                    </span>
                                    {c.status !== 'ok' && <Badge tone="amber">{c.status === 'no_rule' ? t('Manual verification') : t('Needs review')}</Badge>}
                                    {c.headline && <span className="text-end"><span className="block text-xs text-navy-500">{c.headline.label}</span><span className="font-semibold tabular-nums">{formatValue(c.headline.value, c.headline.format, locale, t)}</span></span>}
                                </Link>
                            </li>
                        ))}
                    </ul>
                )}
                <Pagination meta={calculations} />
            </Card>
        </AppLayout>
    );
}
