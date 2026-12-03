import { Link } from '@inertiajs/react';
import { ArrowLeft, ArrowRight, ExternalLink, Gavel, Link2 } from 'lucide-react';
import { Alert, Card, CardBody, CardHeader, PageHeader } from '@/Components/ui';
import AppLayout from '@/Layouts/AppLayout';
import { formatDate } from '@/lib/format';
import { useLocale, useT } from '@/lib/i18n';

type Nav = { id: number; number: string; heading: string } | null;
type Props = {
    act: { slug: string; title: string; short_title: string | null; year: number | null; source_url: string | null };
    section: { id: number; number: string; heading: string; heading_en: string; heading_ur: string | null; explanation: string; explanation_ur: string | null; case_law: { citation: string; note?: string }[]; unverified_case_law: number; keywords: string | null; source_reference: string | null; reviewed_at: string | null; outdated: boolean };
    related: { label: string; id: number | null; heading: string | null }[];
    previous: Nav;
    next: Nav;
};

/** One statute section in English and Urdu (Workspace\LegalTools\LegalLibraryController@section). */
export default function SectionPage({ act, section, related, previous, next }: Props) {
    const t = useT();
    const { locale } = useLocale();
    const actName = act.short_title ?? act.title;

    return (
        <AppLayout title={`${actName} ${section.number}`}>
            <PageHeader title={`${section.number}. ${section.heading_en}`} description={`${act.title}${act.year ? `, ${act.year}` : ''}`}
                breadcrumbs={[{ label: t('Legal Tools'), href: route('legal-tools.index') }, { label: t('Reference library'), href: route('legal-tools.library') }, { label: actName, href: route('legal-tools.acts.show', act.slug) }, { label: section.number }]} />
            {section.outdated && <Alert tone="warning" className="mb-4">{t('This explanation is due for review. Check the section for recent amendments.')}</Alert>}

            <div className="grid gap-4 md:grid-cols-2">
                <Card><CardHeader title={t('Explanation')} /><CardBody className="text-sm leading-relaxed whitespace-pre-line">{section.explanation}</CardBody></Card>
                <Card>
                    <CardHeader title={section.heading_ur ? <span dir="rtl" lang="ur" className="font-urdu text-base">{section.heading_ur}</span> : 'اردو'} />
                    <CardBody dir="rtl" lang="ur" className="font-urdu text-base leading-loose whitespace-pre-line">{section.explanation_ur ?? <span className="text-sm text-navy-500">{t('Urdu explanation not written yet.')}</span>}</CardBody>
                </Card>
            </div>

            <div className="mt-4 grid gap-4 md:grid-cols-2">
                {related.length > 0 && (
                    <Card>
                        <CardHeader title={<span className="inline-flex items-center gap-2"><Link2 className="size-4 text-navy-400" />{t('Related sections')}</span>} />
                        <ul className="flex flex-wrap gap-2 px-5 py-4">
                            {related.map((r) => r.id
                                ? <li key={r.label}><Link href={route('legal-tools.sections.show', [act.slug, r.id])} className="inline-block rounded-full bg-navy-50 px-3 py-1 text-sm hover:bg-navy-100 dark:bg-navy-800" title={r.heading ?? undefined}>{actName} {r.label}</Link></li>
                                : <li key={r.label} className="rounded-full px-3 py-1 text-sm ring-1 ring-navy-200 dark:ring-navy-700">{r.label}</li>)}
                        </ul>
                    </Card>
                )}
                {section.case_law.length > 0 && (
                    <Card>
                        <CardHeader title={<span className="inline-flex items-center gap-2"><Gavel className="size-4 text-navy-400" />{t('Case law')}</span>} />
                        <ul className="space-y-2 px-5 py-4 text-sm">{section.case_law.map((c, i) => <li key={i}><span className="font-semibold">{c.citation}</span>{c.note && <span className="block text-navy-600 dark:text-navy-400">{c.note}</span>}</li>)}</ul>
                    </Card>
                )}
            </div>

            <div className="mt-6 flex flex-wrap items-center justify-between gap-3 text-sm">
                {previous ? <Link href={route('legal-tools.sections.show', [act.slug, previous.id])} className="inline-flex items-center gap-1 underline"><ArrowLeft className="size-4 rtl:rotate-180" />{previous.number}. {previous.heading}</Link> : <span />}
                {next && <Link href={route('legal-tools.sections.show', [act.slug, next.id])} className="inline-flex items-center gap-1 underline">{next.number}. {next.heading}<ArrowRight className="size-4 rtl:rotate-180" /></Link>}
            </div>
            <p className="mt-4 flex flex-wrap gap-x-4 gap-y-1 text-xs text-navy-500">
                <span>{t('Summary for orientation; read the official text before relying on it.')}</span>
                {act.source_url && <a href={act.source_url} target="_blank" rel="noopener noreferrer" className="inline-flex items-center gap-1 underline">{t('Official text')}<ExternalLink className="size-3" /></a>}
                {section.reviewed_at && <span>{t('Last reviewed :date', { date: formatDate(section.reviewed_at, locale) })}</span>}
            </p>
        </AppLayout>
    );
}
