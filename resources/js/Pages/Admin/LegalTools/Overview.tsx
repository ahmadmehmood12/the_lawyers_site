import { Link } from '@inertiajs/react';
import { AlertTriangle, ClipboardCheck, History } from 'lucide-react';
import { Card, CardHeader, EmptyState, PageHeader } from '@/Components/ui';
import AppLayout from '@/Layouts/AppLayout';
import { formatDateTime } from '@/lib/format';
import { useLocale, useT } from '@/lib/i18n';
import { StatusPill, useTypeLabels, type ContentType } from './shared';

type Brief = { type: ContentType; id: number; label: string; status: string; updated_at: string | null; review_due_on: string | null };
type Props = {
    counts: Record<ContentType, Record<string, number>>;
    queue: Brief[];
    outdated: Brief[];
    recent: { id: number; action: string; note: string | null; user: string | null; at: string | null; type: ContentType | false; status_to: string | null }[];
    canPublish: boolean;
};

/** Admin → Legal Tools overview: what is waiting for review, what is out of date, recent changes. */
export default function LegalToolsOverview({ counts, queue, outdated, recent, canPublish }: Props) {
    const t = useT();
    const { locale } = useLocale();
    const labels = useTypeLabels();
    const types = Object.keys(counts) as ContentType[];

    return (
        <AppLayout title={t('Legal Tools content')} area="admin" wide>
            <PageHeader title={t('Legal Tools content')} description={canPublish
                ? t('Review and publish the dictionary, guides, statutes and calculator rules. Nothing reaches lawyers until it is published.')
                : t('Write and edit content, then send it for review. A legal reviewer publishes it.')} />
            <div className="mb-6 grid gap-4 sm:grid-cols-2 xl:grid-cols-5">
                {types.map((type) => (
                    <Link key={type} href={route('admin.legal-tools.index', type)} className="rounded-card border border-navy-100 bg-white p-4 transition hover:border-navy-300 dark:border-navy-800 dark:bg-navy-900">
                        <p className="font-semibold">{labels[type]}</p>
                        <dl className="mt-2 grid grid-cols-2 gap-1 text-xs">
                            {(['published', 'under_review', 'draft', 'archived'] as const).map((s) => (
                                <div key={s} className="flex items-center justify-between gap-1"><dt><StatusPill status={s} /></dt><dd className="font-semibold tabular-nums">{counts[type][s] ?? 0}</dd></div>
                            ))}
                        </dl>
                    </Link>
                ))}
            </div>
            <div className="grid items-start gap-6 lg:grid-cols-2">
                <Card>
                    <CardHeader title={<span className="inline-flex items-center gap-2"><ClipboardCheck className="size-4 text-navy-400" />{t('Waiting for review')}</span>} />
                    {queue.length === 0 ? <EmptyState title={t('Nothing waiting')} /> : (
                        <ul className="divide-y divide-navy-100 dark:divide-navy-800">
                            {queue.map((b) => <li key={`${b.type}-${b.id}`}><Link href={route('admin.legal-tools.index', { type: b.type, status: 'under_review' })} className="flex items-center justify-between gap-3 px-5 py-2.5 text-sm hover:bg-navy-50 dark:hover:bg-navy-800"><span className="min-w-0"><span className="block truncate font-medium">{b.label}</span><span className="text-xs text-navy-500">{labels[b.type]} · {formatDateTime(b.updated_at, locale)}</span></span><StatusPill status={b.status} /></Link></li>)}
                        </ul>
                    )}
                </Card>
                <Card>
                    <CardHeader title={<span className="inline-flex items-center gap-2"><AlertTriangle className="size-4 text-amber-600" />{t('Published but due for review')}</span>} description={t('Past the review date or, for rules, past the end of the effective period.')} />
                    {outdated.length === 0 ? <EmptyState title={t('Everything is current')} /> : (
                        <ul className="divide-y divide-navy-100 dark:divide-navy-800">
                            {outdated.map((b) => <li key={`${b.type}-${b.id}`}><Link href={route('admin.legal-tools.index', { type: b.type, outdated: 1 })} className="block px-5 py-2.5 text-sm hover:bg-navy-50 dark:hover:bg-navy-800"><span className="block font-medium">{b.label}</span><span className="text-xs text-navy-500">{labels[b.type]}{b.review_due_on ? ` · ${t('Review due :date', { date: b.review_due_on })}` : ''}</span></Link></li>)}
                        </ul>
                    )}
                </Card>
                <Card className="lg:col-span-2">
                    <CardHeader title={<span className="inline-flex items-center gap-2"><History className="size-4 text-navy-400" />{t('Recent changes')}</span>} />
                    {recent.length === 0 ? <EmptyState title={t('No changes yet')} /> : (
                        <ul className="divide-y divide-navy-100 text-sm dark:divide-navy-800">
                            {recent.map((r) => <li key={r.id} className="flex flex-wrap items-center gap-x-3 gap-y-1 px-5 py-2.5"><span className="font-medium">{r.user ?? t('System')}</span><span className="text-navy-600 dark:text-navy-300">{r.action}</span>{r.type && <span className="text-navy-500">{labels[r.type]}</span>}{r.status_to && <StatusPill status={r.status_to} />}{r.note && <span className="text-navy-500">“{r.note}”</span>}<span className="ms-auto text-xs text-navy-500">{formatDateTime(r.at, locale)}</span></li>)}
                        </ul>
                    )}
                </Card>
            </div>
        </AppLayout>
    );
}
