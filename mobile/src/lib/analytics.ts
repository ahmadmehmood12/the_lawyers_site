import Constants from 'expo-constants';
import * as Crypto from 'expo-crypto';
import { AppState, Linking, Platform } from 'react-native';

import { request, setExtraHeadersProvider } from '@/api/client';

import { readState, writeState } from './storage';

/**
 * Google Analytics for the app (docs/Features/Google-Analytics.md on the website repo).
 *
 * No Firebase SDK: the server owns the GA4 Measurement Protocol secret (Admin, Settings, Google Analytics).
 *  - Every API call carries X-Analytics-Client-Id / -Session-Id / X-App-Platform / X-App-Version, so the server
 *    sends sign_up, login, generate_lead (booking), case_create… for successful actions by itself.
 *  - Screen views and taps are batched here and posted to POST /api/v1/analytics/events.
 * Turned on only when /api/app/config says analytics.enabled. Never send names, emails or phone numbers.
 */

type Params = Record<string, string | number | boolean | null | undefined>;
type QueuedEvent = { name: string; params: Record<string, string | number> };

const SESSION_TIMEOUT_MS = 30 * 60 * 1000;
const FLUSH_INTERVAL_MS = 10_000;
const MAX_BATCH = 20;

/** null until /api/app/config answers: events wait in the queue meanwhile. */
let enabled: boolean | null = null;
let clientId: string | null = null;
let sessionId = 0;
let lastActivity = 0;
let lastScreen: string | null = null;
let queue: QueuedEvent[] = [];
let started = false;

const appVersion = Constants.expoConfig?.version ?? '1.0.0';

function touchSession(): string {
  const now = Date.now();
  if (!sessionId || now - lastActivity > SESSION_TIMEOUT_MS) {
    sessionId = Math.floor(now / 1000);
  }
  lastActivity = now;
  return String(sessionId);
}

/** Headers for every API request (the server's analytics middleware reads them). */
function analyticsHeaders(): Record<string, string> {
  if (enabled !== true || !clientId) {
    return {};
  }
  return {
    'X-Analytics-Client-Id': clientId,
    'X-Analytics-Session-Id': touchSession(),
    'X-App-Platform': Platform.OS,
    'X-App-Version': appVersion,
  };
}

function clean(params: Params): Record<string, string | number> {
  const out: Record<string, string | number> = {};
  Object.entries(params).forEach(([key, value]) => {
    if (value === undefined || value === null || value === '') {
      return;
    }
    out[key] = typeof value === 'boolean' ? Number(value) : typeof value === 'string' ? value.slice(0, 100) : value;
  });
  return out;
}

async function flush(): Promise<void> {
  if (enabled !== true || !clientId || queue.length === 0) {
    return;
  }
  const batch = queue.slice(0, MAX_BATCH);
  queue = queue.slice(MAX_BATCH);
  try {
    await request('/v1/analytics/events', { method: 'POST', body: { events: batch }, timeoutMs: 8000 });
  } catch {
    // Analytics never disturbs the user: a failed batch is dropped.
  }
}

/** Load (or create) this install's random client ID and start the flush timer. Call once at launch. */
export async function startAnalytics(): Promise<void> {
  if (started) {
    return;
  }
  started = true;
  setExtraHeadersProvider(analyticsHeaders);
  const state = await readState();
  clientId = state.analyticsClientId ?? Crypto.randomUUID();
  if (!state.analyticsClientId) {
    await writeState({ analyticsClientId: clientId });
  }
  setInterval(() => void flush(), FLUSH_INTERVAL_MS);
  AppState.addEventListener('change', (next) => {
    if (next !== 'active') {
      void flush();
    }
  });
}

/** From /api/app/config (analytics.enabled). Events queued before the config arrived are sent or dropped. */
export function setAnalyticsEnabled(value: boolean): void {
  const wasEnabled = enabled === true;
  enabled = value;
  if (!value) {
    queue = [];
    return;
  }
  if (!wasEnabled) {
    queue.unshift({ name: 'app_open', params: { engagement_time_msec: 100 } });
    void flush();
  }
}

export function trackEvent(name: string, params: Params = {}): void {
  if (!started || enabled === false) {
    return;
  }
  queue.push({ name, params: { ...clean(params), engagement_time_msec: 100 } });
  if (queue.length >= MAX_BATCH * 3) {
    queue = queue.slice(-MAX_BATCH * 3);
  }
  if (queue.length >= MAX_BATCH) {
    void flush();
  }
}

/** A screen view, sent as page_view so it lands in GA's "Pages and screens" report. */
export function trackScreen(screen: string | undefined, params: Params = {}): void {
  if (!screen || screen === lastScreen) {
    return;
  }
  lastScreen = screen;
  trackEvent('page_view', { page_title: screen, page_location: `app://munsifi/${screen}`, screen_name: screen, ...params });
}

/** Open a phone, email or WhatsApp link and record contact_click (without the number or address). */
export function openContact(url: string, context?: string): Promise<void> {
  const method = url.startsWith('tel:') ? 'phone' : url.startsWith('mailto:') ? 'email' : /wa\.me|whatsapp/i.test(url) ? 'whatsapp' : 'link';
  trackEvent('contact_click', { method, page_type: context ?? lastScreen ?? undefined });
  return Linking.openURL(url);
}
