import { Link, router } from '@inertiajs/react';
import { ArrowRight, BookOpen, Clock, Library as LibraryIcon, Search } from 'lucide-react';
import { useState, type FormEvent } from 'react';
import { ToolIcon } from '@/Components/legal-tools/ToolIcon';
import { Badge, Card, CardHeader, EmptyState, PageHeader, Pagination, Select } from '@/Components/ui';
import AppLayout from '@/Layouts/AppLayout';
import { cn } from '@/lib/cn';
import { useT } from '@/lib/i18n';
import type { Paginated } from '@/types';
import { useSiteName } from '@/lib/brand';

type Act = { slug: string; title: string; title_en: string; short_title: string | null; year: number | null; jurisdiction_label: string; category: string; category_label: string; description: string | null; sections_count: number };
export type SectionItem = { id: number; number: string; heading: string; excerpt: string; act: { slug: string; title: string; short_title: string | null; year: number | null } | null };
type Filters = { q: string | null; category: string | null; act: string | null };
type Props = { acts: Act[]; guides: { slug: string; title: string; summary: string; icon: string | null }[]; sections: Paginated<SectionItem> | null; filters: Filters; categories: { value: string; label: string }[]; recentSections: SectionItem[] };

/** Statute library and practice guides (Workspace\LegalTools\LegalLibraryController@library). */
export default function Library({ acts, guides, sections, filters, categories, recentSections }: Props) {
    const t = useT();
    const siteName = useSiteName();
    const [q, setQ] = useState(filters.q ?? '');
    const apply = (next: Partial<Filters>) => router.get(route('legal-tools.library'), Object.fromEntries(Object.entries({ ...filters, ...next }).filter(([, v]) => v)), { preserveState: true, preserveScroll: true });
    const submit = (e: FormEvent) => { e.preventDefault(); apply({ q: q.trim() || null }); };

    return (
        <AppLayout title={t('Legal reference library')} wide>
            <PageHeader title={t('Legal reference library')} description={t('Key sections of Pakistani statutes with simple English and Urdu explanations, and practice guides. Search by section number, act, term or keyword.')}
                breadcrumbs={[{ label: t('Legal Tools'), href: route('legal-tools.index') }, { label: t('Reference library') }]} />

            <form onSubmit={submit} className="mb-5 flex flex-wrap gap-3" role="search">
                <label className="relative min-w-64 flex-1">
                    <span className="sr-only">{t('Search sections')}</span>
                    <Search className="pointer-events-none absolute start-4 top-1/2 size-5 -translate-y-1/2 text-navy-400" />
                    <input value={q} onChange={(e) => setQ(e.target.value)} placeholder={t('e.g. 497, Art. 199, O. 39 R. 1, bail, khula, mutation')}
                        className="w-full rounded-card border-0 bg-white py-3 ps-12 text-sm shadow-card ring-1 ring-navy-200 focus:ring-2 focus:ring-navy-600 dark:bg-navy-900 dark:ring-navy-700" />
                </label>
                <Select wrapperClassName="w-56" aria-label={t('Act')} options={acts.map((a) => ({ value: a.slug, label: a.short_title ?? a.title }))} value={filters.act ?? ''} placeholder={t('All acts')} onChange={(e) => apply({ act: e.target.value || null })} />
                <Select wrapperClassName="w-52" aria-label={t('Area of law')} options={categories} value={filters.category ?? ''} placeholder={t('All areas')} onChange={(e) => apply({ category: e.target.value || null })} />
            </form>

            {sections && (
                <Card className="mb-6">
                    <CardHeader title={filters.q ? t('Sections matching “:q”', { q: filters.q }) : t('Sections')} actions={<button type="button" className="text-sm underline" onClick={() => { setQ(''); router.get(route('legal-tools.library')); }}>{t('Clear')}</button>} />
                    {sections.data.length === 0 ? <EmptyState icon={<Search className="size-5" />} title={t('No sections found')} description={t('Try the bare number (497) or a keyword.')} /> : <SectionList sections={sections.data} />}
                    <Pagination meta={sections} />
                </Card>
            )}

            <div className="grid items-start gap-6 xl:grid-cols-[minmax(0,1fr)_22rem]">
                <section>
                    <h2 className="mb-3 font-serif text-xl font-semibold">{t('Statutes')}</h2>
                    {acts.length === 0 ? <Card><EmptyState icon={<LibraryIcon className="size-5" />} title={t('No statutes published yet')} description={t('The :site legal team publishes statutes after review.', { site: siteName })} /></Card> : (
                        <div className="grid gap-4 sm:grid-cols-2">
                            {acts.map((act) => (
                                <Link key={act.slug} href={route('legal-tools.acts.show', act.slug)} className="group flex flex-col rounded-card border border-navy-100 bg-white p-5 transition hover:border-navy-300 hover:shadow-card dark:border-navy-800 dark:bg-navy-900">
                                    <span className="flex flex-wrap gap-1.5"><Badge tone="navy">{act.category_label}</Badge>{act.jurisdiction_label && act.jurisdiction_label !== t('Federal (all Pakistan)') && <Badge tone="gold">{act.jurisdiction_label}</Badge>}</span>
                                    <h3 className="mt-2 font-serif text-lg font-semibold">{act.title}{act.year ? `, ${act.year}` : ''}</h3>
                                    {act.description && <p className="mt-1 line-clamp-2 text-sm text-navy-600 dark:text-navy-300">{act.description}</p>}
                                    <p className="mt-auto flex items-center justify-between pt-4 text-sm"><span className="text-navy-500">{t(':count sections', { count: act.sections_count })}</span><ArrowRight className="size-4 text-navy-400 transition group-hover:translate-x-0.5 rtl:rotate-180" /></p>
                                </Link>
                            ))}
                        </div>
                    )}
                </section>
                <aside className="space-y-6">
                    <Card>
                        <CardHeader title={<span className="inline-flex items-center gap-2"><BookOpen className="size-4 text-navy-400" />{t('Practice guides')}</span>} />
                        {guides.length === 0 ? <p className="px-5 py-4 text-sm text-navy-500">{t('No guides published yet.')}</p> : (
                            <ul className="divide-y divide-navy-100 dark:divide-navy-800">
                                {guides.map((g) => <li key={g.slug}><Link href={route('legal-tools.guides.show', g.slug)} className="flex gap-3 px-5 py-3 hover:bg-navy-50 dark:hover:bg-navy-800"><ToolIcon name={g.icon} className="mt-0.5 size-4 shrink-0 text-gold-600" /><span><span className="block text-sm font-medium">{g.title}</span><span className="line-clamp-2 text-xs text-navy-500">{g.summary}</span></span></Link></li>)}
                            </ul>
                        )}
                    </Card>
                    {recentSections.length > 0 && (
                        <Card>
                            <CardHeader title={<span className="inline-flex items-center gap-2"><Clock className="size-4 text-navy-400" />{t('Recently viewed')}</span>} />
                            <SectionList sections={recentSections} dense />
                        </Card>
                    )}
                </aside>
            </div>
        </AppLayout>
    );
}

export function SectionList({ sections, dense = false, showAct = true }: { sections: SectionItem[]; dense?: boolean; showAct?: boolean }) {
    return (
        <ul className="divide-y divide-navy-100 dark:divide-navy-800">
            {sections.map((s) => s.act && (
                <li key={s.id}>
                    <Link href={route('legal-tools.sections.show', [s.act.slug, s.id])} className={cn('flex gap-4 hover:bg-navy-50 dark:hover:bg-navy-800', dense ? 'px-5 py-2.5' : 'px-5 py-3.5')}>
                        <span className="w-24 shrink-0 font-semibold tabular-nums text-gold-700 dark:text-gold-400">{s.number}</span>
                        <span className="min-w-0">
                            <span className="block text-sm font-medium">{s.heading}</span>
                            {showAct && <span className="text-xs text-navy-500">{s.act.short_title ?? s.act.title}{s.act.year ? ` ${s.act.year}` : ''}</span>}
                            {!dense && <span className="mt-0.5 line-clamp-2 block text-xs text-navy-600 dark:text-navy-400">{s.excerpt}</span>}
                        </span>
                    </Link>
                </li>
            ))}
        </ul>
    );
}
