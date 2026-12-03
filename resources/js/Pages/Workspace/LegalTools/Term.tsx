import { Link } from '@inertiajs/react';
import { AlertTriangle, BookOpen, Calculator, Scale } from 'lucide-react';
import { ToolIcon } from '@/Components/legal-tools/ToolIcon';
import type { ToolSummary } from '@/Components/legal-tools/types';
import { Alert, Badge, Card, CardBody, CardHeader, PageHeader } from '@/Components/ui';
import AppLayout from '@/Layouts/AppLayout';
import { formatDate } from '@/lib/format';
import { useLocale, useT } from '@/lib/i18n';

type TermItem = { slug: string; term: string; term_ur: string | null; category_label: string; summary: string; summary_ur: string | null };
type Props = {
    term: TermItem & { definition: string | null; definition_ur: string | null; provision: string | null; example: string | null; example_ur: string | null; source_reference: string | null; reviewed_at: string | null; outdated: boolean };
    related: TermItem[];
    guides: { slug: string; title: string; icon: string | null }[];
    tools: ToolSummary[];
};

/** One dictionary term in English and Urdu (Workspace\LegalTools\LegalLibraryController@term). */
export default function TermPage({ term, related, guides, tools }: Props) {
    const t = useT();
    const { locale } = useLocale();

    return (
        <AppLayout title={term.term}>
            <PageHeader title={<span className="flex flex-wrap items-baseline gap-x-4 gap-y-1">{term.term}{term.term_ur && <span dir="rtl" lang="ur" className="font-urdu text-2xl font-normal text-navy-600 dark:text-navy-300">{term.term_ur}</span>}</span>}
                breadcrumbs={[{ label: t('Legal Tools'), href: route('legal-tools.index') }, { label: t('Legal dictionary'), href: route('legal-tools.dictionary') }, { label: term.term }]}
                actions={<Badge tone="navy">{term.category_label}</Badge>} />
            {term.outdated && <Alert tone="warning" className="mb-4">{t('This entry is due for review. Check it against the current law.')}</Alert>}

            <div className="grid items-start gap-6 lg:grid-cols-[minmax(0,1fr)_18rem]">
                <div className="space-y-5">
                    <div className="grid gap-4 md:grid-cols-2">
                        <Card><CardHeader title={t('In simple English')} /><CardBody className="space-y-3 text-sm leading-relaxed">
                            <p className="font-medium">{term.summary}</p>
                            {term.definition && <p className="whitespace-pre-line text-navy-700 dark:text-navy-300">{term.definition}</p>}
                        </CardBody></Card>
                        <Card><CardHeader title="اردو میں" /><CardBody dir="rtl" lang="ur" className="font-urdu space-y-3 text-base leading-loose">
                            {term.summary_ur ? <p>{term.summary_ur}</p> : <p className="text-sm text-navy-500">{t('Urdu explanation not written yet.')}</p>}
                            {term.definition_ur && <p className="whitespace-pre-line text-navy-700 dark:text-navy-300">{term.definition_ur}</p>}
                        </CardBody></Card>
                    </div>
                    {term.provision && (
                        <Card><CardBody className="flex gap-3 text-sm"><Scale className="mt-0.5 size-4 shrink-0 text-gold-600" /><span><span className="font-semibold">{t('Relevant law')}: </span>{term.provision}</span></CardBody></Card>
                    )}
                    {(term.example || term.example_ur) && (
                        <Card><CardHeader title={t('Example')} /><CardBody className="space-y-3 text-sm leading-relaxed">
                            {term.example && <p>{term.example}</p>}
                            {term.example_ur && <p dir="rtl" lang="ur" className="font-urdu text-base leading-loose">{term.example_ur}</p>}
                        </CardBody></Card>
                    )}
                    <p className="text-xs text-navy-500">{[term.source_reference && `${t('Source')}: ${term.source_reference}`, term.reviewed_at && t('Last reviewed :date', { date: formatDate(term.reviewed_at, locale) })].filter(Boolean).join(' · ')}</p>
                </div>
                <aside className="space-y-5">
                    {related.length > 0 && (
                        <Card><CardHeader title={t('Related terms')} />
                            <ul className="divide-y divide-navy-100 dark:divide-navy-800">{related.map((r) => <li key={r.slug}><Link href={route('legal-tools.terms.show', r.slug)} className="flex items-center justify-between gap-2 px-5 py-2.5 text-sm hover:bg-navy-50 dark:hover:bg-navy-800"><span className="font-medium">{r.term}</span>{r.term_ur && <span dir="rtl" lang="ur" className="font-urdu text-navy-500">{r.term_ur}</span>}</Link></li>)}</ul>
                        </Card>
                    )}
                    {guides.length > 0 && (
                        <Card><CardHeader title={<span className="inline-flex items-center gap-2"><BookOpen className="size-4 text-navy-400" />{t('Practice guides')}</span>} />
                            <ul className="divide-y divide-navy-100 dark:divide-navy-800">{guides.map((g) => <li key={g.slug}><Link href={route('legal-tools.guides.show', g.slug)} className="flex items-center gap-3 px-5 py-2.5 text-sm hover:bg-navy-50 dark:hover:bg-navy-800"><ToolIcon name={g.icon} className="size-4 text-navy-400" />{g.title}</Link></li>)}</ul>
                        </Card>
                    )}
                    {tools.length > 0 && (
                        <Card><CardHeader title={<span className="inline-flex items-center gap-2"><Calculator className="size-4 text-navy-400" />{t('Calculators')}</span>} />
                            <ul className="divide-y divide-navy-100 dark:divide-navy-800">{tools.map((tool) => <li key={tool.key}><Link href={route('legal-tools.show', tool.key)} className="flex items-center gap-3 px-5 py-2.5 text-sm hover:bg-navy-50 dark:hover:bg-navy-800"><ToolIcon name={tool.icon} className="size-4 text-navy-400" />{tool.name}</Link></li>)}</ul>
                        </Card>
                    )}
                    <p className="flex gap-2 text-xs leading-relaxed text-navy-500"><AlertTriangle className="size-4 shrink-0" />{t('Plain-language explanation for orientation, not legal advice.')}</p>
                </aside>
            </div>
        </AppLayout>
    );
}
