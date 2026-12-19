import { router } from '@inertiajs/react';

/**
 * Google Analytics 4 for the website (docs/Features/Google-Analytics.md).
 *
 * Switched on in Admin, Settings, Google Analytics; the server shares the settings as the `analytics` prop
 * (null when off, so gtag.js is never loaded). What is sent:
 *  - page_view on every Inertia navigation (URL with tokens and private query values removed), with the
 *    page component, the area (public, workspace, portal…) and the language;
 *  - search (public pages only, with the term), view_lawyer_profile / view_firm_profile / view_article /
 *    view_judgment / view_pricing;
 *  - the server's action events (sign_up, login, generate_lead, case_create…), flashed as `ga` after a
 *    successful submit or sent in the X-Analytics-Events header of JSON calls (lib/http.ts);
 *  - contact_click for phone, email and WhatsApp links, and any element with data-ga-event="name"
 *    (extra data-ga-* attributes become params: data-ga-label="hero" → label: "hero").
 * Never sends names, emails, phone numbers or case content.
 */

export type AnalyticsConfig = {
    measurement_id: string;
    debug: boolean;
    track_signed_in: boolean;
    track_admin: boolean;
    respect_dnt: boolean;
    user_id: string | null;
    user_properties: Record<string, string>;
};

export type AnalyticsEvent = { id?: string; name: string; params?: Record<string, string | number> };

type Params = Record<string, string | number | boolean | null | undefined>;

declare global {
    interface Window {
        dataLayer?: unknown[];
        gtag?: (...args: unknown[]) => void;
    }
}

type InertiaPage = { component: string; url: string; props: Record<string, unknown>; flash?: Record<string, unknown> };

/** Events that count even where signed-in tracking is off: they are the sign-up and lead conversions. */
const CONVERSIONS = new Set(['sign_up', 'login', 'generate_lead', 'email_verified', 'onboarding_complete', 'begin_checkout']);
const SEARCH_PARAMS = ['search', 'q', 'text', 'title', 'citation', 'case'];
const SIGNED_IN_KEEP = new Set(['tab', 'page', 'scope', 'status', 'view', 'sort']);
const SENSITIVE_PARAM = /token|signature|expires|email|phone|mobile|cnic|code|password|secret|key|name/i;
const VIEW_EVENTS: Record<string, string> = {
    'Public/Lawyers/Show': 'view_lawyer_profile',
    'Public/Firms/Show': 'view_firm_profile',
    'Public/Articles/Show': 'view_article',
    'Public/Judgments/Show': 'view_judgment',
    'Public/Pricing': 'view_pricing',
};

let config: AnalyticsConfig | null = null;
let currentArea = 'public';
let currentComponent = '';
let lastTrackedUrl: string | null = null;
let lastLocation: string | null = null;
let userKey = '';
const sentIds = new Set<string>();

export function areaOf(component: string): string {
    const top = component.split('/')[0];
    switch (top) {
        case 'Public':
            return 'public';
        case 'Auth':
            return 'auth';
        case 'Workspace':
        case 'Onboarding':
            return 'workspace';
        case 'Portal':
            return 'portal';
        case 'Admin':
            return 'admin';
        case 'Errors':
            return 'error';
        default:
            return 'account';
    }
}

function areaTracked(area: string): boolean {
    if (!config) {
        return false;
    }
    if (area === 'admin') {
        return config.track_admin;
    }
    return ['workspace', 'portal', 'account'].includes(area) ? config.track_signed_in : true;
}

function privacyOptOut(cfg: AnalyticsConfig): boolean {
    if (!cfg.respect_dnt) {
        return false;
    }
    const nav = navigator as Navigator & { globalPrivacyControl?: boolean; msDoNotTrack?: string };
    return nav.doNotTrack === '1' || nav.msDoNotTrack === '1' || nav.globalPrivacyControl === true;
}

function gtag(...args: unknown[]): void {
    window.gtag?.(...args);
}

/** Load gtag.js once, the first time the server says Google Analytics is on. */
function load(cfg: AnalyticsConfig): void {
    if (window.gtag) {
        return;
    }
    window.dataLayer = window.dataLayer || [];
    window.gtag = function gtagShim() {
        // gtag.js reads the `arguments` object itself, not an array.
        // eslint-disable-next-line prefer-rest-params
        window.dataLayer!.push(arguments);
    };
    gtag('js', new Date());
    gtag('config', cfg.measurement_id, {
        send_page_view: false,
        ...(cfg.debug ? { debug_mode: true } : {}),
        ...(cfg.user_id ? { user_id: cfg.user_id } : {}),
    });
    const script = document.createElement('script');
    script.async = true;
    script.src = `https://www.googletagmanager.com/gtag/js?id=${encodeURIComponent(cfg.measurement_id)}`;
    document.head.appendChild(script);
}

function applyUser(cfg: AnalyticsConfig): void {
    const key = `${cfg.user_id ?? ''}|${JSON.stringify(cfg.user_properties)}`;
    if (key === userKey) {
        return;
    }
    userKey = key;
    gtag('set', { user_id: cfg.user_id ?? null });
    gtag('set', 'user_properties', cfg.user_properties);
}

/** Absolute URL without tokens in the path and without private query values. */
export function cleanUrl(href: string, area: string): string {
    const url = new URL(href, window.location.origin);
    url.pathname = url.pathname
        .split('/')
        .map((segment) => (segment.length >= 24 && /\d/.test(segment) && /^[A-Za-z0-9_\-.]+$/.test(segment) ? ':token' : segment))
        .join('/');
    const publicPage = area === 'public' || area === 'error';
    [...url.searchParams.keys()].forEach((key) => {
        const keep = key.startsWith('utm_') || ['gclid', 'fbclid'].includes(key) || (publicPage ? !SENSITIVE_PARAM.test(key) || SEARCH_PARAMS.includes(key) : SIGNED_IN_KEEP.has(key));
        if (!keep) {
            url.searchParams.delete(key);
        }
    });
    url.hash = '';
    return url.toString();
}

export function trackEvent(name: string, params: Params = {}): void {
    if (!config || !window.gtag || (!areaTracked(currentArea) && !CONVERSIONS.has(name))) {
        return;
    }
    const clean = Object.fromEntries(Object.entries(params).filter(([, value]) => value !== undefined && value !== null && value !== ''));
    gtag('event', name, { area: currentArea, page_type: currentComponent, ...clean });
}

/** Server action events (flash `ga` or the X-Analytics-Events header). Each id is sent once. */
export function trackServerEvents(events: unknown): void {
    if (!Array.isArray(events)) {
        return;
    }
    events.forEach((event: AnalyticsEvent) => {
        if (!event || typeof event.name !== 'string') {
            return;
        }
        if (event.id) {
            if (sentIds.has(event.id)) {
                return;
            }
            sentIds.add(event.id);
        }
        trackEvent(event.name, event.params ?? {});
    });
}

/** Read the X-Analytics-Events header of a JSON response (lib/http.ts). */
export function trackEventsHeader(value: string | null): void {
    if (!value) {
        return;
    }
    try {
        trackServerEvents(JSON.parse(atob(value)));
    } catch {
        // A malformed header is ignored; analytics never breaks the page.
    }
}

function pageView(page: InertiaPage): void {
    const location = cleanUrl(page.url, currentArea);
    const url = new URL(page.url, window.location.origin);
    const referrer = lastLocation;
    lastLocation = location;
    // Let <Head> set the new title first.
    window.setTimeout(() => {
        gtag('event', 'page_view', {
            page_location: location,
            page_title: document.title,
            ...(referrer ? { page_referrer: referrer } : {}),
            page_type: page.component,
            area: currentArea,
            language: document.documentElement.lang || undefined,
        });

        if (currentArea === 'public') {
            const term = SEARCH_PARAMS.map((key) => url.searchParams.get(key)?.trim()).find((value) => value);
            if (term) {
                trackEvent('search', { search_term: term.slice(0, 100), search_area: page.component });
            }
            const view = VIEW_EVENTS[page.component];
            if (view) {
                trackEvent(view, { item_slug: url.pathname.split('/').filter(Boolean).pop() });
            }
        }
    }, 150);
}

function onNavigate(page: InertiaPage): void {
    const cfg = (page.props.analytics as AnalyticsConfig | null | undefined) ?? null;
    if (!cfg || privacyOptOut(cfg)) {
        config = null;
        return;
    }
    config = cfg;
    load(cfg);
    applyUser(cfg);
    currentComponent = page.component;
    currentArea = areaOf(page.component);

    // Reloads, polling and a submit that returns to the same page are not new page views.
    const key = page.url;
    if (key === lastTrackedUrl || !areaTracked(currentArea)) {
        return;
    }
    lastTrackedUrl = key;
    pageView(page);
}

function contactMethod(href: string): string | null {
    if (href.startsWith('tel:')) {
        return 'phone';
    }
    if (href.startsWith('mailto:')) {
        return 'email';
    }
    if (/^whatsapp:|\/\/(api\.)?wa\.me\/|whatsapp\.com\/(send|message)/i.test(href)) {
        return 'whatsapp';
    }
    return null;
}

function onClick(event: MouseEvent): void {
    if (!config) {
        return;
    }
    const target = event.target instanceof Element ? event.target : null;
    const tagged = target?.closest<HTMLElement>('[data-ga-event]');
    if (tagged?.dataset.gaEvent) {
        const params: Params = {};
        Object.entries(tagged.dataset).forEach(([key, value]) => {
            if (key.startsWith('ga') && key !== 'gaEvent' && value) {
                const name = key.slice(2).replace(/^./, (c) => c.toLowerCase()).replace(/[A-Z]/g, (c) => `_${c.toLowerCase()}`);
                params[name] = value.slice(0, 100);
            }
        });
        trackEvent(tagged.dataset.gaEvent, params);
    }
    const link = target?.closest<HTMLAnchorElement>('a[href]');
    const method = link ? contactMethod(link.getAttribute('href') ?? '') : null;
    if (method) {
        trackEvent('contact_click', { method });
    }
}

let started = false;

/** Called once from app.tsx, before the app mounts, so the first page view is not missed. */
export function setupAnalytics(): void {
    if (started || typeof window === 'undefined') {
        return;
    }
    started = true;
    router.on('navigate', (event) => onNavigate(event.detail.page as unknown as InertiaPage));
    router.on('flash', (event) => trackServerEvents((event.detail.flash as Record<string, unknown>).ga));
    document.addEventListener('click', onClick, { capture: true });
}
