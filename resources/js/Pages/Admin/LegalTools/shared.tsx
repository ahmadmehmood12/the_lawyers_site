import { AlertTriangle, History } from 'lucide-react';
import { useEffect, useState } from 'react';
import { Badge, Modal } from '@/Components/ui';
import { formatDateTime } from '@/lib/format';
import { useLocale, useT } from '@/lib/i18n';

export type ContentType = 'terms' | 'guides' | 'acts' | 'sections' | 'rules';

export function useTypeLabels() {
    const t = useT();
    return { terms: t('Dictionary'), guides: t('Guides'), acts: t('Statutes'), sections: t('Sections'), rules: t('Calculator rules') } as Record<ContentType, string>;
}

export function StatusPill({ status, label, outdated }: { status: string; label?: string; outdated?: boolean }) {
    const t = useT();
    const tone = ({ draft: 'neutral', under_review: 'amber', published: 'green', archived: 'navy' } as const)[status as 'draft'] ?? 'neutral';
    const text = label ?? ({ draft: t('Draft'), under_review: t('Under review'), published: t('Published'), archived: t('Archived') } as Record<string, string>)[status] ?? status;
    return (
        <span className="inline-flex flex-wrap gap-1">
            <Badge tone={tone}>{text}</Badge>
            {outdated && <Badge tone="red" icon={<AlertTriangle className="size-3" />}>{t('Review due')}</Badge>}
        </span>
    );
}

type Revision = { id: number; action: string; status_from: string | null; status_to: string | null; fields: string[]; changes: Record<string, { from: unknown; to: unknown }>; note: string | null; user: string | null; at: string | null };

/** Amendment history of one item (who changed what and when). */
export function HistoryModal({ type, id, title, onClose }: { type: ContentType; id: number | null; title: string; onClose: () => void }) {
    const t = useT();
    const { locale } = useLocale();
    const [rows, setRows] = useState<Revision[] | null>(null);
    useEffect(() => {
        if (id === null) return;
        setRows(null);
        fetch(route('admin.legal-tools.history', [type, id]), { headers: { Accept: 'application/json' }, credentials: 'same-origin' })
            .then((r) => r.json()).then((d: { history: Revision[] }) => setRows(d.history)).catch(() => setRows([]));
    }, [type, id]);
    const actions: Record<string, string> = { created: t('Created'), updated: t('Edited'), submitted: t('Sent for review'), published: t('Published'), returned: t('Returned to draft'), archived: t('Archived'), restored: t('Restored'), deleted: t('Deleted') };
    const show = (v: unknown) => (v === null || v === undefined || v === '' ? '—' : typeof v === 'object' ? JSON.stringify(v) : String(v));

    return (
        <Modal open={id !== null} onClose={onClose} title={<span className="inline-flex items-center gap-2"><History className="size-4" />{t('History')}</span>} description={title} size="lg">
            {rows === null ? <p className="text-sm text-navy-500">{t('Loading…')}</p> : rows.length === 0 ? <p className="text-sm text-navy-500">{t('No history yet.')}</p> : (
                <ol className="max-h-[60vh] space-y-3 overflow-y-auto">
                    {rows.map((r) => (
                        <li key={r.id} className="rounded-lg border border-navy-100 px-3 py-2 text-sm dark:border-navy-800">
                            <p className="flex flex-wrap items-center gap-2"><span className="font-semibold">{actions[r.action] ?? r.action}</span>{r.status_to && <StatusPill status={r.status_to} />}<span className="text-xs text-navy-500">{r.user ?? t('System')} · {formatDateTime(r.at, locale)}</span></p>
                            {r.note && <p className="mt-1 text-navy-700 dark:text-navy-300">“{r.note}”</p>}
                            {r.fields.length > 0 && (
                                <details className="mt-1"><summary className="cursor-pointer text-xs text-navy-500">{t('Changed: :fields', { fields: r.fields.join(', ') })}</summary>
                                    <dl className="mt-1 space-y-1 text-xs">{Object.entries(r.changes).map(([f, c]) => <div key={f}><dt className="font-medium">{f}</dt><dd className="break-words text-navy-500"><del>{show(c.from)}</del> → <ins className="no-underline">{show(c.to)}</ins></dd></div>)}</dl>
                                </details>
                            )}
                        </li>
                    ))}
                </ol>
            )}
        </Modal>
    );
}
