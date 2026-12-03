import { Link } from '@inertiajs/react';
import { BookOpen, Calculator, HelpCircle, Scale } from 'lucide-react';
import { useState } from 'react';
import { ToolIcon } from '@/Components/legal-tools/ToolIcon';
import type { ToolSummary } from '@/Components/legal-tools/types';
import { Alert, Card, CardHeader, PageHeader, Tabs } from '@/Components/ui';
import AppLayout from '@/Layouts/AppLayout';
import { formatDate } from '@/lib/format';
import { useLocale, useT } from '@/lib/i18n';

type Props = {
    guide: {
        slug: string; icon: string | null; title: string; title_ur: string | null; summary: string; summary_ur: string | null;
        sections: { heading: string; heading_ur?: string | null; body: string; body_ur?: string | null }[];
        faqs: { q: string; q_ur?: string | null; a: string; a_ur?: string | null }[];
        references: { label: string; act: string | null; section_id: number | null }[];
        reviewed_at: string | null; outdated: boolean;
    };
    tools: ToolSummary[];
    others: { slug: string; title: string; icon: string | null }[];
};

/** A practice guide in English or Urdu (Workspace\LegalTools\LegalLibraryController@guide). */
export default function GuidePage({ guide, tools, others }: Props) {
    const t = useT();
    const { locale } = useLocale();
    const [lang, setLang] = useState<'en' | 'ur'>(locale === 'ur' ? 'ur' : 'en');
    const ur = lang === 'ur';
    const pick = (en: string, urdu?: string | null) => (ur && urdu ? urdu : en);
    const textProps = ur ? { dir: 'rtl' as const, lang: 'ur', className: 'font-urdu text-base leading-loose' } : { className: 'text-sm leading-relaxed' };

    return (
        <AppLayout title={guide.title}>
            <PageHeader title={<span className="inline-flex items-center gap-3"><span className="grid size-10 place-items-center rounded-xl bg-gold-50 text-gold-700 dark:bg-gold-500/10 dark:text-gold-300"><ToolIcon name={guide.icon} /></span>{guide.title}</span>}
                description={guide.summary}
                breadcrumbs={[{ label: t('Legal Tools'), href: route('legal-tools.index') }, { label: t('Reference library'), href: route('legal-tools.library') }, { label: guide.title }]} />
            {guide.outdated && <Alert tone="warning" className="mb-4">{t('This guide is due for review. Check it against the current law.')}</Alert>}

            <div className="grid items-start gap-6 lg:grid-cols-[minmax(0,1fr)_18rem]">
                <article className="space-y-5">
                    <Tabs tabs={[{ key: 'en', label: 'English' }, { key: 'ur', label: 'اردو' }]} active={lang} onChange={(k) => setLang(k as 'en' | 'ur')} />
                    {ur && guide.title_ur && <h2 dir="rtl" lang="ur" className="font-urdu text-2xl">{guide.title_ur}</h2>}
                    {ur && guide.summary_ur && <p {...textProps}>{guide.summary_ur}</p>}
                    {guide.sections.map((s, i) => (
                        <Card key={i}>
                            <CardHeader title={<span {...(ur ? { dir: 'rtl', lang: 'ur', className: 'font-urdu text-lg' } : {})}>{pick(s.heading, s.heading_ur)}</span>} />
                            <div className="space-y-3 px-5 py-4" dir={ur ? 'rtl' : undefined}>
                                {pick(s.body, s.body_ur).split(/\n\n+/).map((p, j) => <p key={j} {...textProps}>{p}</p>)}
                            </div>
                        </Card>
                    ))}
                    {guide.faqs.length > 0 && (
                        <Card>
                            <CardHeader title={<span className="inline-flex items-center gap-2"><HelpCircle className="size-4 text-navy-400" />{t('Frequently asked questions')}</span>} />
                            <div className="divide-y divide-navy-100 dark:divide-navy-800" dir={ur ? 'rtl' : undefined}>
                                {guide.faqs.map((f, i) => (
                                    <details key={i} className="px-5 py-3">
                                        <summary className={`cursor-pointer font-semibold ${ur ? 'font-urdu text-base' : 'text-sm'}`}>{pick(f.q, f.q_ur)}</summary>
                                        <p {...textProps}>{pick(f.a, f.a_ur)}</p>
                                    </details>
                                ))}
                            </div>
                        </Card>
                    )}
                    <p className="text-xs text-navy-500">{t('General guidance on Pakistani law, not legal advice.')} {guide.reviewed_at && t('Last reviewed :date', { date: formatDate(guide.reviewed_at, locale) })}</p>
                </article>
                <aside className="space-y-5">
                    {tools.length > 0 && (
                        <Card><CardHeader title={<span className="inline-flex items-center gap-2"><Calculator className="size-4 text-navy-400" />{t('Calculators')}</span>} />
                            <ul className="divide-y divide-navy-100 dark:divide-navy-800">{tools.map((tool) => <li key={tool.key}><Link href={route('legal-tools.show', tool.key)} className="flex items-center gap-3 px-5 py-2.5 text-sm hover:bg-navy-50 dark:hover:bg-navy-800"><ToolIcon name={tool.icon} className="size-4 text-navy-400" />{tool.name}</Link></li>)}</ul>
                        </Card>
                    )}
                    {guide.references.length > 0 && (
                        <Card><CardHeader title={<span className="inline-flex items-center gap-2"><Scale className="size-4 text-navy-400" />{t('Legal references')}</span>} />
                            <ul className="space-y-1.5 px-5 py-4 text-sm">{guide.references.map((r, i) => <li key={i}>{r.act && r.section_id ? <Link href={route('legal-tools.sections.show', [r.act, r.section_id])} className="underline">{r.label}</Link> : r.act ? <Link href={route('legal-tools.acts.show', r.act)} className="underline">{r.label}</Link> : r.label}</li>)}</ul>
                        </Card>
                    )}
                    {others.length > 0 && (
                        <Card><CardHeader title={<span className="inline-flex items-center gap-2"><BookOpen className="size-4 text-navy-400" />{t('Other guides')}</span>} />
                            <ul className="divide-y divide-navy-100 dark:divide-navy-800">{others.map((g) => <li key={g.slug}><Link href={route('legal-tools.guides.show', g.slug)} className="flex items-center gap-3 px-5 py-2.5 text-sm hover:bg-navy-50 dark:hover:bg-navy-800"><ToolIcon name={g.icon} className="size-4 text-navy-400" />{g.title}</Link></li>)}</ul>
                        </Card>
                    )}
                </aside>
            </div>
        </AppLayout>
    );
}
