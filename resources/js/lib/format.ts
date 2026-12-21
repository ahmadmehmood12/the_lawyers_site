/** Locale-aware formatting helpers. Urdu uses ur-PK with Latin digits for legal clarity. */
const intlLocale = (locale: string) => (locale === 'ur' ? 'ur-PK-u-nu-latn' : 'en-PK');

export function formatMoney(amount: number | string | null | undefined, locale = 'en'): string {
    const value = Number(amount ?? 0);
    return new Intl.NumberFormat(intlLocale(locale), { style: 'currency', currency: 'PKR', maximumFractionDigits: 0 }).format(value);
}

export function formatNumber(value: number | string | null | undefined, locale = 'en'): string {
    return new Intl.NumberFormat(intlLocale(locale)).format(Number(value ?? 0));
}

/** Plan storage is stored in MB and always shown in GB: 500 -> "0.5 GB", 20000 -> "20 GB". */
export function formatStorage(megabytes: number | null | undefined, locale = 'en'): string {
    const gigabytes = Number(megabytes ?? 0) / 1000;
    return `${new Intl.NumberFormat(intlLocale(locale), { maximumFractionDigits: 2 }).format(gigabytes)} GB`;
}

export function formatDate(value: string | null | undefined, locale = 'en', options?: Intl.DateTimeFormatOptions): string {
    if (!value) return '—';
    const date = value.length === 10 ? new Date(`${value}T00:00:00`) : new Date(value);
    return new Intl.DateTimeFormat(intlLocale(locale), options ?? { day: 'numeric', month: 'short', year: 'numeric' }).format(date);
}

export function formatDateTime(value: string | null | undefined, locale = 'en'): string {
    return formatDate(value, locale, { day: 'numeric', month: 'short', year: 'numeric', hour: 'numeric', minute: '2-digit' });
}

export function formatTime(value: string | null | undefined, locale = 'en'): string {
    if (!value) return '';
    const [h, m] = value.split(':').map(Number);
    const date = new Date();
    date.setHours(h, m, 0, 0);
    return new Intl.DateTimeFormat(intlLocale(locale), { hour: 'numeric', minute: '2-digit' }).format(date);
}

export function formatBytes(bytes: number): string {
    if (bytes < 1024) return `${bytes} B`;
    if (bytes < 1024 * 1024) return `${(bytes / 1024).toFixed(1)} KB`;
    return `${(bytes / 1024 / 1024).toFixed(1)} MB`;
}

export function todayIso(): string {
    const d = new Date();
    return `${d.getFullYear()}-${String(d.getMonth() + 1).padStart(2, '0')}-${String(d.getDate()).padStart(2, '0')}`;
}

/** "3 minutes ago" / "in 2 hours", in the interface language. */
export function formatRelative(value: string | null | undefined, locale = 'en', now: number = Date.now()): string {
    if (!value) return '—';
    const seconds = Math.round((new Date(value).getTime() - now) / 1000);
    const units: [Intl.RelativeTimeFormatUnit, number][] = [['day', 86400], ['hour', 3600], ['minute', 60], ['second', 1]];
    const [unit, size] = units.find(([, s]) => Math.abs(seconds) >= s) ?? ['second', 1];
    return new Intl.RelativeTimeFormat(intlLocale(locale), { numeric: 'auto' }).format(Math.round(seconds / size), unit);
}

/** Run time: "840 ms", "12.4 s", "3 min 05 s", "1 h 02 min". */
export function formatDuration(milliseconds: number | null | undefined): string {
    if (milliseconds === null || milliseconds === undefined) return '—';
    if (milliseconds < 1000) return `${Math.round(milliseconds)} ms`;
    if (milliseconds < 60_000) return `${(milliseconds / 1000).toFixed(1)} s`;
    const minutes = Math.floor(milliseconds / 60_000);
    if (minutes < 60) return `${minutes} min ${String(Math.round((milliseconds % 60_000) / 1000)).padStart(2, '0')} s`;
    return `${Math.floor(minutes / 60)} h ${String(minutes % 60).padStart(2, '0')} min`;
}
