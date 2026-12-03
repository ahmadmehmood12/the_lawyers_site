import { Link, router } from '@inertiajs/react';
import { BookA, Search } from 'lucide-react';
import { useState, type FormEvent } from 'react';
import { Badge, Card, EmptyState, PageHeader, Pagination } from '@/Components/ui';
import AppLayout from '@/Layouts/AppLayout';
import { cn } from '@/lib/cn';
import { useT } from '@/lib/i18n';
import type { Paginated } from '@/types';

type Term = { slug: string; term: string; term_ur: string | null; category: string; category_label: string; summary: string; summary_ur: string | null };
type Filters = { q: string | null; category: string | null; letter: string | null };

/** Bilingual legal dictionary (Workspace\LegalTools\LegalLibraryController@dictionary). */
export default function Dictionary({ terms, filters, categories, letters }: { terms: Paginated<Term>; filters: Filters; categories: { value: string; label: string }[]; letters: string[] }) {
    const t = useT();
    const [q, setQ] = useState(filters.q ?? '');
    const apply = (next: Partial<Filters>) => router.get(route('legal-tools.dictionary'), Object.fromEntries(Object.entries({ ...filters, ...next }).filter(([, v]) => v)), { preserveState: true, preserveScroll: true });
    const submit = (e: FormEvent) => { e.preventDefault(); apply({ q: q.trim() || null, letter: null }); };
    const chip = (active: boolean) => cn('rounded-full px-3 py-1 text-xs font-medium ring-1 transition', active ? 'bg-navy-900 text-white ring-navy-900 dark:bg-gold-500 dark:text-navy-950 dark:ring-gold-500' : 'bg-white text-navy-700 ring-navy-200 hover:ring-navy-400 dark:bg-navy-900 dark:text-navy-200 dark:ring-navy-700');

    return (
        <AppLayout title={t('Legal dictionary')} wide>
            <PageHeader title={t('Legal dictionary')} description={t('Pakistani legal terms explained in simple English and Urdu, with the governing provision and an example.')}
                breadcrumbs={[{ label: t('Legal Tools'), href: route('legal-tools.index') }, { label: t('Legal dictionary') }]} />
            <form onSubmit={submit} className="relative mb-4" role="search">
                <Search className="pointer-events-none absolute start-4 top-1/2 size-5 -translate-y-1/2 text-navy-400" />
                <input value={q} onChange={(e) => setQ(e.target.value)} placeholder={t('Search in English or Urdu, e.g. bail, خلع, mutation')} aria-label={t('Search terms')}
                    className="w-full rounded-card border-0 bg-white py-3 ps-12 text-sm shadow-card ring-1 ring-navy-200 focus:ring-2 focus:ring-navy-600 dark:bg-navy-900 dark:ring-navy-700" />
            </form>
            <div className="mb-3 flex flex-wrap gap-2">
                <button type="button" className={chip(!filters.category)} onClick={() => apply({ category: null })}>{t('All')}</button>
                {categories.map((c) => <button key={c.value} type="button" className={chip(filters.category === c.value)} onClick={() => apply({ category: c.value })}>{c.label}</button>)}
            </div>
            <nav aria-label={t('Browse by letter')} className="mb-5 flex flex-wrap gap-1">
                {letters.map((l) => <button key={l} type="button" onClick={() => apply({ letter: filters.letter === l ? null : l, q: null })} className={cn('grid size-8 place-items-center rounded-md text-sm font-semibold', filters.letter === l ? 'bg-gold-500 text-navy-950' : 'text-navy-600 hover:bg-navy-100 dark:text-navy-300 dark:hover:bg-navy-800')}>{l}</button>)}
            </nav>
            <Card>
                {terms.data.length === 0 ? <EmptyState icon={<BookA className="size-5" />} title={t('No terms found')} description={t('Try another spelling or search in Urdu.')} /> : (
                    <ul className="grid divide-y divide-navy-100 md:grid-cols-2 md:divide-y-0 dark:divide-navy-800">
                        {terms.data.map((term) => (
                            <li key={term.slug} className="md:border-b md:border-navy-100 md:odd:border-e dark:md:border-navy-800">
                                <Link href={route('legal-tools.terms.show', term.slug)} className="block h-full px-5 py-4 hover:bg-navy-50 dark:hover:bg-navy-800">
                                    <span className="flex items-baseline justify-between gap-3">
                                        <span className="font-serif text-lg font-semibold">{term.term}</span>
                                        {term.term_ur && <span dir="rtl" lang="ur" className="font-urdu text-lg text-navy-700 dark:text-navy-200">{term.term_ur}</span>}
                                    </span>
                                    <Badge tone="neutral" className="mt-1">{term.category_label}</Badge>
                                    <span className="mt-2 line-clamp-2 block text-sm text-navy-600 dark:text-navy-300">{term.summary}</span>
                                </Link>
                            </li>
                        ))}
                    </ul>
                )}
                <Pagination meta={terms} />
            </Card>
        </AppLayout>
    );
}
