import { formatDate, formatMoney, formatNumber } from '@/lib/format';
import type { Format, ToolField, VisibleIf, Inputs } from './types';

/** Formats one result value the way the PDF does (CalculationReport::format). */
export function formatValue(value: unknown, format: Format | undefined, locale: string, t: (k: string, r?: Record<string, string | number>) => string): string {
    if (value === null || value === undefined || value === '') return '—';
    switch (format) {
        case 'money':
            return formatMoney(Number(value), locale);
        case 'percent':
            return `${new Intl.NumberFormat(locale === 'ur' ? 'ur-PK-u-nu-latn' : 'en-PK', { maximumFractionDigits: 4 }).format(Number(value))}%`;
        case 'number':
        case 'area':
            return new Intl.NumberFormat(locale === 'ur' ? 'ur-PK-u-nu-latn' : 'en-PK', { maximumFractionDigits: 4 }).format(Number(value));
        case 'days':
            return t(Number(value) === 1 ? ':count day' : ':count days', { count: formatNumber(Number(value), locale) });
        case 'date':
            return formatDate(String(value), locale);
        default:
            return String(value);
    }
}

const truthy = (v: unknown) => v === true || v === 1 || v === '1' || v === 'true' || (typeof v === 'number' && v > 0) || (typeof v === 'string' && v !== '' && v !== '0' && v !== 'false');

/** Same rule as LegalTool::isVisible on the server. */
export function isVisible(cond: VisibleIf | undefined, values: Inputs): boolean {
    if (!cond) return true;
    const value = values[cond.field];
    if (cond.equals !== undefined) return String(value ?? '') === String(cond.equals);
    if (cond.in) return cond.in.map(String).includes(String(value ?? ''));
    if (cond.falsy) return !truthy(value);
    return truthy(value);
}

/** Options of a select narrowed by `filter_by` (e.g. court-fee rules for the chosen province and court). */
export function filteredOptions(field: ToolField, values: Inputs) {
    const options = field.options ?? [];
    if (!field.filter_by) return options;
    return options.filter((o) => Object.entries(field.filter_by ?? {}).every(([metaKey, fieldKey]) => {
        const want = values[fieldKey];
        const have = o.meta?.[metaKey];
        if (metaKey === 'jurisdiction') return have === want || have === 'federal';
        return have === null || have === undefined || have === want;
    }));
}
