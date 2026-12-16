import { AlertTriangle, BookOpen, ExternalLink, ListOrdered, ShieldAlert } from 'lucide-react';
import { Alert, Badge, BarList, Card, CardHeader } from '@/Components/ui';
import { DonutChart } from '@/Components/ui/AnalyticsCharts';
import { cn } from '@/lib/cn';
import { useLocale, useT } from '@/lib/i18n';
import { formatValue } from './format';
import type { InputLine, ToolResult as Result } from './types';
import { useSiteName } from '@/lib/brand';

/**
 * Standard calculator result (App\Services\LegalTools\ResultBuilder): status banner, headline,
 * figures, chart, tables, warnings, explanations, steps, rules applied, references, disclaimer.
 * Also used for printing (print:* classes) and on the saved-calculation page.
 */
export function ToolResultView({ result, inputs, compact = false }: { result: Result; inputs?: InputLine[]; compact?: boolean }) {
    const t = useT();
    const siteName = useSiteName();
    const { locale } = useLocale();
    const fmt = (v: unknown, f?: Parameters<typeof formatValue>[1]) => formatValue(v, f, locale, t);
    const tone = (tone: string | null) => ({ green: 'text-verdant-700 dark:text-verdant-300', gold: 'text-gold-700 dark:text-gold-300', red: 'text-red-700 dark:text-red-300' })[tone ?? ''] ?? 'text-navy-900 dark:text-white';

    return (
        <div className="space-y-5">
            {result.status !== 'ok' && (
                <Alert tone={result.status === 'no_rule' ? 'danger' : 'warning'} title={result.status === 'no_rule' ? t('Manual verification required') : t('Review by a lawyer required')}>
                    {result.status === 'no_rule' ? t('No published rule covers part of this calculation. Do not rely on a figure until it is verified from the current law and notifications.') : t('This case has features the calculator cannot settle on its own. Read the warnings below.')}
                </Alert>
            )}

            {result.headline && (
                <div className="rounded-card bg-navy-900 px-5 py-5 text-white shadow-card dark:bg-navy-800 print:border print:border-navy-300 print:bg-white print:text-navy-900">
                    <p className="text-xs font-medium uppercase tracking-wide text-gold-300 print:text-navy-500">{result.headline.label}</p>
                    <p className="mt-1 font-serif text-3xl font-semibold tabular-nums">{fmt(result.headline.value, result.headline.format)}</p>
                    {result.headline.caption && <p className="mt-1 text-sm text-white/75 print:text-navy-600">{result.headline.caption}</p>}
                </div>
            )}

            {result.summary.length > 0 && (
                <dl className="grid gap-3 sm:grid-cols-2">
                    {result.summary.map((item, i) => (
                        <div key={i} className="rounded-lg border border-navy-100 px-4 py-3 dark:border-navy-800">
                            <dt className="text-xs text-navy-500">{item.label}</dt>
                            <dd className={cn('mt-0.5 text-lg font-semibold tabular-nums', tone(item.tone))}>{fmt(item.value, item.format)}</dd>
                        </div>
                    ))}
                </dl>
            )}

            {result.warnings.length > 0 && (
                <div className="space-y-2">
                    {result.warnings.map((w, i) => <Alert key={i} tone={w.tone === 'danger' ? 'danger' : w.tone === 'info' ? 'info' : 'warning'}>{w.text}</Alert>)}
                </div>
            )}

            {result.chart && result.chart.items.length > 1 && !compact && (
                <Card className="break-inside-avoid">
                    <CardHeader title={result.chart.title} />
                    <div className="px-5 py-4">
                        {result.chart.type === 'donut'
                            ? <DonutChart data={result.chart.items.map((it, i) => ({ key: String(i), label: it.label, value: it.value }))} format={(v) => fmt(v, result.chart?.format)} />
                            : <BarList data={result.chart.items} format={(v) => fmt(v, result.chart?.format)} />}
                    </div>
                </Card>
            )}

            {result.tables.map((table, ti) => (
                <Card key={ti} className="overflow-hidden break-inside-avoid">
                    <CardHeader title={table.title} />
                    <div className="overflow-x-auto">
                        <table className="w-full text-sm">
                            <thead className="bg-navy-50 text-xs text-navy-600 dark:bg-navy-800 dark:text-navy-300">
                                <tr>{table.columns.map((c) => <th key={c.key} className={cn('px-4 py-2 font-semibold whitespace-nowrap', c.align === 'end' ? 'text-end' : 'text-start')}>{c.label}</th>)}</tr>
                            </thead>
                            <tbody className="divide-y divide-navy-100 dark:divide-navy-800">
                                {table.rows.map((row, ri) => (
                                    <tr key={ri}>{table.columns.map((c) => <td key={c.key} className={cn('px-4 py-2 align-top', c.align === 'end' && 'text-end tabular-nums whitespace-nowrap')}>{fmt(row[c.key], c.format)}</td>)}</tr>
                                ))}
                            </tbody>
                            {table.footer && (
                                <tfoot className="border-t-2 border-navy-200 font-semibold dark:border-navy-700">
                                    <tr>{table.columns.map((c, ci) => <td key={c.key} className={cn('px-4 py-2', c.align === 'end' && 'text-end tabular-nums whitespace-nowrap')}>{table.footer && c.key in table.footer ? fmt(table.footer[c.key], ci === 0 ? 'text' : c.format) : ''}</td>)}</tr>
                                </tfoot>
                            )}
                        </table>
                    </div>
                </Card>
            ))}

            {inputs && inputs.length > 0 && (
                <Card className="break-inside-avoid">
                    <CardHeader title={t('Inputs')} />
                    <dl className="divide-y divide-navy-100 text-sm dark:divide-navy-800">
                        {inputs.map((line, i) => (
                            <div key={i} className="grid gap-1 px-5 py-2 sm:grid-cols-[40%_1fr]">
                                <dt className="text-navy-500">{line.label}</dt>
                                <dd className="font-medium">
                                    {line.items ? line.items.map((item, j) => <div key={j}>{j + 1}. {item.map((p) => `${p.label}: ${p.value}`).join(' · ')}</div>) : line.value}
                                </dd>
                            </div>
                        ))}
                    </dl>
                </Card>
            )}

            {result.explanations.length > 0 && (
                <Card className="break-inside-avoid">
                    <CardHeader title={t('Explanation')} />
                    <div className="divide-y divide-navy-100 dark:divide-navy-800">
                        {result.explanations.map((e, i) => (
                            <details key={i} open={compact ? false : i < 6} className="group px-5 py-3">
                                <summary className="cursor-pointer list-none text-sm font-semibold text-navy-900 marker:hidden dark:text-white">{e.title}</summary>
                                <p className="mt-1.5 text-sm leading-relaxed whitespace-pre-line text-navy-700 dark:text-navy-300">{e.body}</p>
                            </details>
                        ))}
                    </div>
                </Card>
            )}

            {result.steps.length > 0 && (
                <Card className="break-inside-avoid">
                    <CardHeader title={<span className="inline-flex items-center gap-2"><ListOrdered className="size-4 text-navy-400" />{t('How it was calculated')}</span>} />
                    <ol className="space-y-2 px-5 py-4 text-sm">
                        {result.steps.map((s, i) => (
                            <li key={i} className="grid gap-1 sm:grid-cols-[12rem_1fr]">
                                <span className="font-medium text-navy-900 dark:text-white">{s.label}</span>
                                <span className="text-navy-700 dark:text-navy-300">{s.detail}</span>
                            </li>
                        ))}
                    </ol>
                </Card>
            )}

            {result.notes.length > 0 && (
                <ul className="list-disc space-y-1 ps-5 text-sm text-navy-700 dark:text-navy-300">{result.notes.map((n, i) => <li key={i}>{n}</li>)}</ul>
            )}

            {result.rules.length > 0 && (
                <Card className="break-inside-avoid">
                    <CardHeader title={<span className="inline-flex items-center gap-2"><ShieldAlert className="size-4 text-navy-400" />{t('Rules applied')}</span>} description={t('Each figure comes from a rule maintained by the :site legal team, with its source and effective date.', { site: siteName })} />
                    <ul className="divide-y divide-navy-100 text-sm dark:divide-navy-800">
                        {result.rules.map((r) => (
                            <li key={r.id} className="px-5 py-3">
                                <p className="flex flex-wrap items-center gap-2 font-medium">{r.name}<Badge tone="navy">{r.jurisdiction_label}</Badge>{r.outdated && <Badge tone="amber" icon={<AlertTriangle className="size-3" />}>{t('Review due')}</Badge>}</p>
                                <p className="mt-0.5 text-xs text-navy-500">
                                    {[r.provision, r.schedule, r.effective_from && t('In force from :date', { date: fmt(r.effective_from, 'date') }), r.reviewed_at && t('Last reviewed :date', { date: fmt(r.reviewed_at, 'date') })].filter(Boolean).join(' · ')}
                                </p>
                                {r.source && <p className="mt-0.5 text-xs text-navy-500">{t('Source')}: {r.source_url ? <a href={r.source_url} target="_blank" rel="noopener noreferrer" className="underline">{r.source}</a> : r.source}</p>}
                                {r.notes && <p className="mt-1 text-xs text-navy-600 dark:text-navy-400">{r.notes}</p>}
                            </li>
                        ))}
                    </ul>
                </Card>
            )}

            {result.references.length > 0 && (
                <div className="break-inside-avoid">
                    <h3 className="mb-2 inline-flex items-center gap-2 text-sm font-semibold"><BookOpen className="size-4 text-navy-400" />{t('Legal references')}</h3>
                    <ul className="space-y-1 text-sm">
                        {result.references.map((ref, i) => (
                            <li key={i}><span className="font-medium">{ref.label}</span>{ref.detail && <span className="text-navy-600 dark:text-navy-400"> — {ref.detail}</span>}{ref.url && <a href={ref.url} target="_blank" rel="noopener noreferrer" className="ms-1 inline-flex text-navy-500"><ExternalLink className="size-3.5" /></a>}</li>
                        ))}
                    </ul>
                </div>
            )}

            <p className="rounded-lg border border-navy-100 bg-navy-50/60 px-4 py-3 text-xs leading-relaxed text-navy-600 dark:border-navy-800 dark:bg-navy-900 dark:text-navy-400"><span className="font-semibold">{t('Disclaimer')}:</span> {result.disclaimer}</p>
        </div>
    );
}
