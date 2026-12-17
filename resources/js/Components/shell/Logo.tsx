import { usePage } from '@inertiajs/react';
import { splitBrand } from '@/lib/brand';
import { cn } from '@/lib/cn';
import type { SharedProps } from '@/types';
import { BrandEmblem, BrandWordmark } from './BrandMark';

/**
 * The site mark and name from Admin, Settings, Branding. Without an uploaded logo it draws the Munsifi emblem
 * (branding/). While the site is called Munsifi the name is the outlined wordmark; another name is set as text,
 * the first word ink and the words after it gold (splitBrand).
 */
export function Logo({ className, inverted, size = 'md' }: { className?: string; inverted?: boolean; size?: 'md' | 'lg' }) {
    const { app } = usePage<SharedProps>().props;
    const name = app?.name || 'Munsifi';
    const [first, rest] = splitBrand(name);
    const mark = size === 'lg' ? 'size-11' : 'size-8';

    return (
        <span className={cn('inline-flex items-center gap-2.5', className)}>
            {app?.logo_url ? (
                <img src={app.logo_url} alt="" className={cn(mark, 'rounded-md object-contain')} />
            ) : (
                <span className={cn('flex items-center justify-center rounded-md', mark, inverted ? 'bg-gold-500 text-navy-950' : 'bg-navy-900 text-gold-300 dark:bg-gold-500 dark:text-navy-950')}>
                    <BrandEmblem variant={size === 'lg' ? 'full' : 'tiny'} className={size === 'lg' ? 'w-8' : 'w-[21px]'} />
                </span>
            )}
            {name.trim().toLowerCase() === 'munsifi' ? (
                <BrandWordmark title={name} className={cn(size === 'lg' ? 'h-[19px]' : 'h-[15px]', inverted ? 'text-white' : 'text-navy-900 dark:text-white')} />
            ) : (
                <span className={cn('font-serif font-semibold tracking-tight', size === 'lg' ? 'text-2xl' : 'text-lg', inverted ? 'text-white' : 'text-navy-900 dark:text-white')}>
                    {first}
                    {rest && (
                        <>
                            {name.includes(' ') ? ' ' : ''}
                            <span className="text-gold-500">{rest}</span>
                        </>
                    )}
                </span>
            )}
        </span>
    );
}
