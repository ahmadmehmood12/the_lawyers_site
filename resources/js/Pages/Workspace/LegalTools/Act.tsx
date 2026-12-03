import { ExternalLink, ListTree } from 'lucide-react';
import { useMemo, useState } from 'react';
import { Alert, Badge, Card, CardHeader, EmptyState, PageHeader } from '@/Components/ui';
import AppLayout from '@/Layouts/AppLayout';
import { formatDate } from '@/lib/format';
import { useLocale, useT } from '@/lib/i18n';
import { SectionList, type SectionItem } from './Library';

type Props = {
    act: { slug: string; title: string; short_title: string | null; year: number | null; jurisdiction_label: string; category_label: string; description: string | null; source_url: string | null; reviewed_at: string | null; outdated: boolean };
    sections: SectionItem[];
};

/** One statute and its sections (Workspace\LegalTools\LegalLibraryController@act). */
export default function ActPage({ act, sections }: Props) {
    const t = useT();
    const { locale } = useLocale();
    const [filter, setFilter] = useState('');
    const shown = useMemo(() => {
        const f = filter.trim().toLowerCase();
        return f ? sections.filter((s) => s.number.toLowerCase().includes(f) || s.heading.toLowerCase().includes(f)) : sections;
    }, [sections, filter]);

    return (
        <AppLayout title={act.short_title ?? act.title}>
            <PageHeader title={`${act.title}${act.year ? `, ${act.year}` : ''}`} description={act.description ?? undefined}
                breadcrumbs={[{ label: t('Legal Tools'), href: route('legal-tools.index') }, { label: t('Reference library'), href: route('legal-tools.library') }, { label: act.short_title ?? act.title }]}
                actions={<div className="flex flex-wrap gap-1.5"><Badge tone="navy">{act.category_label}</Badge><Badge tone="neutral">{act.jurisdiction_label}</Badge></div>} />
            {act.outdated && <Alert tone="warning" className="mb-4">{t('This statute entry is due for review. Check for amendments.')}</Alert>}
            <Card>
                <CardHeader title={<span className="inline-flex items-center gap-2"><ListTree className="size-4 text-navy-400" />{t('Key sections')} ({sections.length})</span>}
                    actions={<input value={filter} onChange={(e) => setFilter(e.target.value)} placeholder={t('Filter by number or heading')} aria-label={t('Filter sections')} className="w-56 rounded-lg border-0 py-1.5 text-sm ring-1 ring-navy-300 focus:ring-2 focus:ring-navy-600 dark:bg-navy-900 dark:ring-navy-700" />} />
                {shown.length === 0 ? <EmptyState title={t('No sections match')} /> : <SectionList sections={shown} showAct={false} />}
            </Card>
            <p className="mt-4 flex flex-wrap gap-x-4 gap-y-1 text-xs text-navy-500">
                <span>{t('Selected sections with explanations, not the full text.')}</span>
                {act.source_url && <a href={act.source_url} target="_blank" rel="noopener noreferrer" className="inline-flex items-center gap-1 underline">{t('Official text')}<ExternalLink className="size-3" /></a>}
                {act.reviewed_at && <span>{t('Last reviewed :date', { date: formatDate(act.reviewed_at, locale) })}</span>}
            </p>
        </AppLayout>
    );
}
