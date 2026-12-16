import { Check, ChevronDown, Copy, Search } from 'lucide-react';
import { useMemo, useState } from 'react';
import { controlClasses } from '@/Components/ui';
import { cn } from '@/lib/cn';
import { useT } from '@/lib/i18n';

export type PlaceholderField = { key: string; label: string; description: string; sample: string };
export type PlaceholderGroup = { key: string; label: string; fields: PlaceholderField[] };

/**
 * Named-variable picker for notification templates ({{client.name}}): searchable, grouped by
 * category, click to insert at the cursor of the field last focused, or copy. Only the variables
 * the event can fill are listed (NotificationPlaceholders::catalog). docs/Features/Notification-Templates.md
 */
export function PlaceholderPicker({ groups, onInsert, target, className }: { groups: PlaceholderGroup[]; onInsert: (key: string) => void; target?: string | null; className?: string }) {
    const t = useT();
    const [search, setSearch] = useState('');
    const [closed, setClosed] = useState<Record<string, boolean>>({});
    const [copied, setCopied] = useState<string | null>(null);

    const filtered = useMemo(() => {
        const term = search.trim().toLowerCase();
        if (!term) return groups;
        return groups
            .map((group) => ({ ...group, fields: group.fields.filter((f) => `${f.key} ${f.label} ${f.description} ${group.label}`.toLowerCase().includes(term)) }))
            .filter((group) => group.fields.length > 0);
    }, [groups, search]);

    function copy(key: string) {
        void navigator.clipboard?.writeText(`{{${key}}}`);
        setCopied(key);
        window.setTimeout(() => setCopied((current) => (current === key ? null : current)), 1500);
    }

    return (
        <div className={cn('flex flex-col', className)}>
            <div className="border-b border-navy-100 p-3 dark:border-navy-800">
                <div className="relative">
                    <Search className="pointer-events-none absolute start-3 top-1/2 size-4 -translate-y-1/2 text-navy-400" />
                    <input type="search" value={search} onChange={(e) => setSearch(e.target.value)} placeholder={t('Search variables…')} aria-label={t('Search variables')} className={controlClasses(false, 'ps-9')} />
                </div>
                <p className="mt-2 text-xs text-navy-500">{target ? t('Click a variable to insert it into “:field”.', { field: target }) : t('Click in a field, then click a variable to insert it.')}</p>
            </div>
            <div className="max-h-[32rem] flex-1 overflow-y-auto">
                {filtered.length === 0 && <p className="px-4 py-8 text-center text-sm text-navy-500">{t('No variables match.')}</p>}
                {filtered.map((group) => {
                    const open = search.trim() !== '' || !closed[group.key];
                    return (
                        <section key={group.key} className="border-b border-navy-100 last:border-0 dark:border-navy-800">
                            <button type="button" onClick={() => setClosed((c) => ({ ...c, [group.key]: !c[group.key] }))} className="flex w-full items-center justify-between px-4 py-2 text-start text-xs font-semibold tracking-wide text-navy-500 uppercase hover:bg-navy-50 dark:hover:bg-navy-800/60" aria-expanded={open}>
                                <span>{group.label} <span className="font-normal normal-case">({group.fields.length})</span></span>
                                <ChevronDown className={cn('size-4 transition-transform', !open && '-rotate-90 rtl:rotate-90')} />
                            </button>
                            {open && (
                                <ul className="pb-1">
                                    {group.fields.map((field) => (
                                        <li key={field.key} className="group flex items-start gap-1 px-2">
                                            <button
                                                type="button"
                                                onMouseDown={(e) => e.preventDefault()}
                                                onClick={() => onInsert(field.key)}
                                                className="min-w-0 flex-1 rounded-md px-2 py-1.5 text-start hover:bg-gold-50 focus-visible:bg-gold-50 dark:hover:bg-navy-800"
                                                title={t('Insert')}
                                            >
                                                <span className="flex flex-wrap items-baseline gap-x-2">
                                                    <span className="text-sm font-medium text-navy-900 dark:text-white">{field.label}</span>
                                                    <code className="text-[11px] text-gold-700 dark:text-gold-400" dir="ltr">{`{{${field.key}}}`}</code>
                                                </span>
                                                {field.description && <span className="block text-xs text-navy-500">{field.description}</span>}
                                                {field.sample !== '' && <span className="block truncate text-xs text-navy-400">{t('e.g.')} {field.sample}</span>}
                                            </button>
                                            <button type="button" onClick={() => copy(field.key)} className="mt-1 rounded-md p-1.5 text-navy-400 hover:bg-navy-100 hover:text-navy-700 dark:hover:bg-navy-800" title={t('Copy')} aria-label={t('Copy :key', { key: field.key })}>
                                                {copied === field.key ? <Check className="size-3.5 text-green-600" /> : <Copy className="size-3.5" />}
                                            </button>
                                        </li>
                                    ))}
                                </ul>
                            )}
                        </section>
                    );
                })}
            </div>
        </div>
    );
}

/**
 * Inserts `{{key}}` into a text input or textarea at its saved cursor and returns the new value.
 */
export function insertAtCursor(element: HTMLInputElement | HTMLTextAreaElement | null, value: string, key: string): { value: string; caret: number } {
    const token = `{{${key}}}`;
    const start = element?.selectionStart ?? value.length;
    const end = element?.selectionEnd ?? value.length;
    return { value: value.slice(0, start) + token + value.slice(end), caret: start + token.length };
}
