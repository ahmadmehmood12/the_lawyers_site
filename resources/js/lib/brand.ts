/**
 * Splits the site name for the two-tone wordmark: the first word stays ink, the rest is gold
 * ("Law Partners" → "Law" + "Partners"). A single word ending in "Diary" splits before "Diary";
 * any other single word (e.g. "Munsifi") stays one tone.
 */
import { usePage } from '@inertiajs/react';
import type { SharedProps } from '@/types';

/** The site name set in Admin, Settings, Branding (default "Munsifi"). */
export function useSiteName(): string {
    return usePage<SharedProps>().props.app?.name || 'Munsifi';
}

export function splitBrand(name: string): [string, string | null] {
    const trimmed = name.trim();
    const space = trimmed.indexOf(' ');
    if (space > 0) return [trimmed.slice(0, space), trimmed.slice(space + 1)];
    const diary = trimmed.match(/^(.+?)(Diary)$/);
    return diary ? [diary[1], diary[2]] : [trimmed, null];
}
