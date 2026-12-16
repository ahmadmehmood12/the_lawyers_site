import { Link, router } from '@inertiajs/react';
import { ArrowRight, BookA, Clock, FileText, History, Library, Search, Sparkles } from 'lucide-react';
import { useMemo, useState, type FormEvent, type ReactNode } from 'react';
import { ToolIcon } from '@/Components/legal-tools/ToolIcon';
import type { ToolSummary } from '@/Components/legal-tools/types';
import { Badge, Card, CardHeader, EmptyState, LinkButton, PageHeader } from '@/Components/ui';
import AppLayout from '@/Layouts/AppLayout';
import { cn } from '@/lib/cn';
import { useT } from '@/lib/i18n';
import { useSiteName } from '@/lib/brand';

type Category = { key: string; name: string; description: string; icon: string };
type Term = { slug: string; term: string; term_ur: string | null; category_label: string; summary: string; summary_ur: string | null };
type Guide = { slug: string; category: string; title: string; summary: string; icon: string | null };
type SectionHit = { id: number; number: string; heading: string; excerpt: string; act: { slug: string; short_title: string | null; title: string } | null };
type Props = {
    categories: Category[];
    tools: ToolSummary[];
    recentTools: ToolSummary[];
    popularTools: ToolSummary[];
    recentTerms: Term[];
    guides: Guide[];
    counts: { terms: number; acts: number; sections: number; saved: number };
    q: string;
    results: { tools: ToolSummary[]; terms: Term[]; sections: SectionHit[]; guides: { slug: string; title: string; summary: string }[] } | null;
};

/** Legal Tools landing page (Workspace\LegalTools\LegalToolController@index). */
export default function LegalToolsIndex({ categories, tools, recentTools, popularTools, recentTerms, guides, counts, q, results }: Props) {
    const t = useT();
    const siteName = useSiteName();
    const [query, setQuery] = useState(q);
    const [category, setCategory] = useState<string>('all');
    const shown = useMemo(() => tools.filter((tool) => category === 'all' || tool.category === category), [tools, category]);
    const submit = (e: FormEvent) => {
        e.preventDefault();
        router.get(route('legal-tools.index'), query.trim() ? { q: query.trim() } : {}, { preserveState: true, preserveScroll: true });
    };

    return (
        <AppLayout title={t('Legal Tools')} wide>
            <PageHeader title={t('Legal Tools & Resources')}
                description={t('Calculators, a bilingual legal dictionary, statute sections and practice guides for Pakistani practice. Every result shows the rule it used and its source.')}
                actions={<LinkButton href={route('legal-tools.calculations.index')} variant="secondary" icon={<History className="size-4" />}>{t('Saved calculations')} ({counts.saved})</LinkButton>} />

            <form onSubmit={submit} className="mb-6" role="search">
                <label className="relative block">
                    <span className="sr-only">{t('Search Legal Tools')}</span>
                    <Search className="pointer-events-none absolute start-4 top-1/2 size-5 -translate-y-1/2 text-navy-400" />
                    <input value={query} onChange={(e) => setQuery(e.target.value)} placeholder={t('Search tools, terms (bail, khula, mutation), sections (497, Art. 199) or guides…')}
                        className="w-full rounded-card border-0 bg-white py-3.5 ps-12 pe-28 text-sm shadow-card ring-1 ring-navy-200 placeholder:text-navy-400 focus:ring-2 focus:ring-navy-600 dark:bg-navy-900 dark:ring-navy-700" />
                    <button type="submit" className="absolute end-2 top-1/2 -translate-y-1/2 rounded-lg bg-navy-900 px-4 py-2 text-sm font-semibold text-white dark:bg-gold-500 dark:text-navy-950">{t('Search')}</button>
                </label>
            </form>

            {results && <SearchResults results={results} q={q} onClear={() => { setQuery(''); router.get(route('legal-tools.index')); }} />}

            <div className="mb-4 flex flex-wrap gap-2" role="tablist" aria-label={t('Categories')}>
                {[{ key: 'all', name: t('All tools'), icon: 'calculator' }, ...categories].map((c) => {
                    const isLink = c.key === 'dictionary' || c.key === 'reference';
                    const classes = cn('inline-flex items-center gap-2 rounded-full px-3.5 py-1.5 text-sm font-medium ring-1 transition', category === c.key ? 'bg-navy-900 text-white ring-navy-900 dark:bg-gold-500 dark:text-navy-950 dark:ring-gold-500' : 'bg-white text-navy-700 ring-navy-200 hover:ring-navy-400 dark:bg-navy-900 dark:text-navy-200 dark:ring-navy-700');
                    return isLink ? (
                        <Link key={c.key} href={route(c.key === 'dictionary' ? 'legal-tools.dictionary' : 'legal-tools.library')} className={classes}><ToolIcon name={c.icon} className="size-4" />{c.name}</Link>
                    ) : (
                        <button key={c.key} type="button" role="tab" aria-selected={category === c.key} onClick={() => setCategory(c.key)} className={classes}><ToolIcon name={c.icon} className="size-4" />{c.name}</button>
                    );
                })}
            </div>

            <div className="grid items-start gap-6 xl:grid-cols-[minmax(0,1fr)_22rem]">
                <div className="space-y-6">
                    {category === 'all' && recentTools.length > 0 && (
                        <section>
                            <h2 className="mb-3 inline-flex items-center gap-2 text-sm font-semibold text-navy-600 dark:text-navy-300"><Clock className="size-4" />{t('Recently used')}</h2>
                            <div className="grid gap-3 sm:grid-cols-2 lg:grid-cols-4">{recentTools.map((tool) => <ToolCard key={tool.key} tool={tool} compact />)}</div>
                        </section>
                    )}
                    {categories.filter((c) => (category === 'all' || c.key === category) && shown.some((tool) => tool.category === c.key)).map((c) => (
                        <section key={c.key}>
                            <div className="mb-3">
                                <h2 className="font-serif text-xl font-semibold">{c.name}</h2>
                                <p className="text-sm text-navy-500">{c.description}</p>
                            </div>
                            <div className="grid gap-4 sm:grid-cols-2">
                                {shown.filter((tool) => tool.category === c.key).map((tool) => <ToolCard key={tool.key} tool={tool} />)}
                                {c.key === 'family' && guides.filter((g) => g.category === 'family' && !tools.some((tool) => tool.guide === g.slug)).map((g) => (
                                    <Link key={g.slug} href={route('legal-tools.guides.show', g.slug)} className="group flex gap-4 rounded-card border border-dashed border-navy-200 bg-white p-5 transition hover:border-navy-400 dark:border-navy-700 dark:bg-navy-900">
                                        <span className="grid size-11 shrink-0 place-items-center rounded-xl bg-navy-50 text-navy-700 dark:bg-navy-800 dark:text-navy-200"><ToolIcon name={g.icon} /></span>
                                        <span className="min-w-0"><Badge tone="navy">{t('Guide')}</Badge><span className="mt-1 block font-semibold">{g.title}</span><span className="mt-1 line-clamp-2 block text-sm text-navy-600 dark:text-navy-300">{g.summary}</span></span>
                                    </Link>
                                ))}
                            </div>
                        </section>
                    ))}
                </div>

                <aside className="space-y-6">
                    <Card>
                        <CardHeader title={t('Resources')} />
                        <ul className="divide-y divide-navy-100 dark:divide-navy-800">
                            <ResourceLink href={route('legal-tools.dictionary')} icon={<BookA className="size-5" />} title={t('Legal dictionary')} hint={t(':count terms in English and Urdu', { count: counts.terms })} />
                            <ResourceLink href={route('legal-tools.library')} icon={<Library className="size-5" />} title={t('Legal reference library')} hint={t(':acts statutes · :sections sections', { acts: counts.acts, sections: counts.sections })} />
                            <ResourceLink href={route('legal-tools.calculations.index')} icon={<FileText className="size-5" />} title={t('Saved calculations')} hint={t(':count saved', { count: counts.saved })} />
                        </ul>
                    </Card>
                    <Card>
                        <CardHeader title={<span className="inline-flex items-center gap-2"><Sparkles className="size-4 text-gold-600" />{t('Popular tools')}</span>} />
                        <ul className="divide-y divide-navy-100 dark:divide-navy-800">
                            {popularTools.map((tool) => <ResourceLink key={tool.key} href={route('legal-tools.show', tool.key)} icon={<ToolIcon name={tool.icon} />} title={tool.name} />)}
                        </ul>
                    </Card>
                    <Card>
                        <CardHeader title={t('Recently viewed terms')} />
                        {recentTerms.length === 0 ? <p className="px-5 py-4 text-sm text-navy-500">{t('Terms you open in the dictionary appear here.')}</p> : (
                            <ul className="divide-y divide-navy-100 dark:divide-navy-800">
                                {recentTerms.map((term) => (
                                    <li key={term.slug}>
                                        <Link href={route('legal-tools.terms.show', term.slug)} className="flex items-center justify-between gap-3 px-5 py-2.5 hover:bg-navy-50 dark:hover:bg-navy-800">
                                            <span className="text-sm font-medium">{term.term}</span>
                                            {term.term_ur && <span dir="rtl" lang="ur" className="font-urdu text-sm text-navy-600 dark:text-navy-300">{term.term_ur}</span>}
                                        </Link>
                                    </li>
                                ))}
                            </ul>
                        )}
                    </Card>
                    <p className="text-xs leading-relaxed text-navy-500">{t('Legal Tools give estimates and general information, not legal advice. Rates, fees and periods come from rules reviewed by the :site legal team; always check the current law and notifications.', { site: siteName })}</p>
                </aside>
            </div>
        </AppLayout>
    );
}

function ToolCard({ tool, compact = false }: { tool: ToolSummary; compact?: boolean }) {
    const t = useT();
    return (
        <Link href={route('legal-tools.show', tool.key)} className={cn('group flex rounded-card border border-navy-100 bg-white transition hover:-translate-y-0.5 hover:border-navy-300 hover:shadow-card dark:border-navy-800 dark:bg-navy-900 dark:hover:border-navy-600', compact ? 'items-center gap-3 p-3' : 'flex-col p-5')}>
            <span className={cn('grid shrink-0 place-items-center rounded-xl bg-gold-50 text-gold-700 dark:bg-gold-500/10 dark:text-gold-300', compact ? 'size-9' : 'mb-4 size-11')}><ToolIcon name={tool.icon} className={compact ? 'size-4' : 'size-5'} /></span>
            {compact ? <span className="truncate text-sm font-semibold">{tool.name}</span> : (
                <>
                    <h3 className="font-serif text-lg font-semibold">{tool.name}</h3>
                    <p className="mt-1.5 text-sm leading-relaxed text-navy-600 dark:text-navy-300">{tool.description}</p>
                    <p className="mt-auto inline-flex items-center gap-1 pt-4 text-sm font-semibold text-navy-900 group-hover:gap-2 dark:text-white">{t('Open')}<ArrowRight className="size-4 transition-all rtl:rotate-180" /></p>
                </>
            )}
        </Link>
    );
}

function ResourceLink({ href, icon, title, hint }: { href: string; icon: ReactNode; title: string; hint?: string }) {
    return (
        <li>
            <Link href={href} className="flex items-center gap-3 px-5 py-3 hover:bg-navy-50 dark:hover:bg-navy-800">
                <span className="text-navy-500">{icon}</span>
                <span className="min-w-0 flex-1"><span className="block text-sm font-medium">{title}</span>{hint && <span className="text-xs text-navy-500">{hint}</span>}</span>
                <ArrowRight className="size-4 text-navy-300 rtl:rotate-180" />
            </Link>
        </li>
    );
}

function SearchResults({ results, q, onClear }: { results: NonNullable<Props['results']>; q: string; onClear: () => void }) {
    const t = useT();
    const empty = results.tools.length + results.terms.length + results.sections.length + results.guides.length === 0;
    return (
        <Card className="mb-6">
            <CardHeader title={t('Results for “:q”', { q })} actions={<button type="button" onClick={onClear} className="text-sm text-navy-500 underline">{t('Clear')}</button>} />
            {empty ? <EmptyState icon={<Search className="size-5" />} title={t('Nothing found')} description={t('Try a section number (e.g. 497), an English or Urdu term, or the name of a calculator.')} /> : (
                <div className="grid gap-6 p-5 md:grid-cols-2">
                    {results.tools.length > 0 && <ResultGroup title={t('Calculators')}>{results.tools.map((tool) => <Hit key={tool.key} href={route('legal-tools.show', tool.key)} title={tool.name} hint={tool.description} />)}</ResultGroup>}
                    {results.terms.length > 0 && <ResultGroup title={t('Dictionary')}>{results.terms.map((term) => <Hit key={term.slug} href={route('legal-tools.terms.show', term.slug)} title={term.term + (term.term_ur ? ` · ${term.term_ur}` : '')} hint={term.summary} />)}</ResultGroup>}
                    {results.sections.length > 0 && <ResultGroup title={t('Statute sections')}>{results.sections.map((s) => s.act && <Hit key={s.id} href={route('legal-tools.sections.show', [s.act.slug, s.id])} title={`${s.act.short_title ?? s.act.title} ${s.number} — ${s.heading}`} hint={s.excerpt} />)}</ResultGroup>}
                    {results.guides.length > 0 && <ResultGroup title={t('Guides')}>{results.guides.map((g) => <Hit key={g.slug} href={route('legal-tools.guides.show', g.slug)} title={g.title} hint={g.summary} />)}</ResultGroup>}
                </div>
            )}
        </Card>
    );
}

function ResultGroup({ title, children }: { title: string; children: ReactNode }) {
    return <div><h3 className="mb-2 text-xs font-semibold uppercase tracking-wide text-gold-700 dark:text-gold-400">{title}</h3><ul className="space-y-2">{children}</ul></div>;
}

function Hit({ href, title, hint }: { href: string; title: string; hint?: string }) {
    return <li><Link href={href} className="block rounded-lg px-3 py-2 hover:bg-navy-50 dark:hover:bg-navy-800"><span className="block text-sm font-semibold">{title}</span>{hint && <span className="line-clamp-2 text-xs text-navy-500">{hint}</span>}</Link></li>;
}
