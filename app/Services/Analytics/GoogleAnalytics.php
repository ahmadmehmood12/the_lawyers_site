<?php

namespace App\Services\Analytics;

use App\Jobs\SendGoogleAnalyticsEvents;
use App\Models\Setting;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Throwable;

/**
 * Google Analytics 4 for the website and the mobile app (docs/Features/Google-Analytics.md).
 *
 * - Website: gtag.js in the browser. Page views are sent by resources/js/lib/analytics.ts on every Inertia
 *   navigation; actions (case created, lead, sign-up…) are collected here during the request, then flashed
 *   to the browser by RecordGoogleAnalyticsEvents, which sends them with gtag.
 * - Mobile app: the server sends the same action events through the GA4 Measurement Protocol (queued job),
 *   identified by the app's X-Analytics-Client-Id header; screen views come from POST /api/v1/analytics/events.
 *
 * Settings (Admin, Settings, Google Analytics): ga_enabled, ga_measurement_id, ga_track_signed_in, ga_track_admin,
 * ga_send_user_id, ga_respect_dnt, ga_debug, ga_app_enabled, ga_app_measurement_id, ga_api_secret (encrypted).
 * No names, emails, phone numbers or case content are ever sent.
 */
class GoogleAnalytics
{
    public const MeasurementIdPattern = '/^G-[A-Z0-9]{4,20}$/';

    public const NamePattern = '/^[a-zA-Z][a-zA-Z0-9_]{0,39}$/';

    /** Event names GA4 reserves for itself (Measurement Protocol reference). */
    public const ReservedEvents = [
        'ad_activeview', 'ad_click', 'ad_exposure', 'ad_impression', 'ad_query', 'ad_reward', 'adunit_exposure',
        'app_background', 'app_clear_data', 'app_exception', 'app_remove', 'app_store_refund',
        'app_store_subscription_cancel', 'app_store_subscription_convert', 'app_store_subscription_renew',
        'app_update', 'app_upgrade', 'dynamic_link_app_open', 'dynamic_link_app_update', 'dynamic_link_first_open',
        'error', 'first_open', 'first_visit', 'in_app_purchase', 'notification_dismiss', 'notification_foreground',
        'notification_open', 'notification_receive', 'os_update', 'session_start', 'session_start_with_rollout',
        'user_engagement',
    ];

    private const ReservedPrefixes = ['_', 'ga_', 'google_', 'firebase_'];

    private const MaxParams = 25;

    private const MaxValueLength = 100;

    /** @var list<array{id: string, name: string, params: array<string, string|int|float>}> */
    private array $pending = [];

    public function isEnabled(): bool
    {
        return Setting::get('ga_enabled', '0') === '1';
    }

    public function webMeasurementId(): ?string
    {
        $id = strtoupper(trim((string) Setting::get('ga_measurement_id', '')));

        return preg_match(self::MeasurementIdPattern, $id) ? $id : null;
    }

    /** The app's own web data stream, or the website's when none is set. */
    public function appMeasurementId(): ?string
    {
        $id = strtoupper(trim((string) Setting::get('ga_app_measurement_id', '')));

        return preg_match(self::MeasurementIdPattern, $id) ? $id : $this->webMeasurementId();
    }

    public function apiSecret(): ?string
    {
        return Setting::getSecret('ga_api_secret') ?: null;
    }

    /** Website tracking is on: gtag.js loads and actions are flashed to the browser. */
    public function webActive(): bool
    {
        return $this->isEnabled() && $this->webMeasurementId() !== null;
    }

    /** Mobile app tracking is on: the server forwards app events through the Measurement Protocol. */
    public function appActive(): bool
    {
        return $this->isEnabled()
            && Setting::get('ga_app_enabled', '0') === '1'
            && $this->appMeasurementId() !== null
            && $this->apiSecret() !== null;
    }

    public function tracksSignedInAreas(): bool
    {
        return Setting::get('ga_track_signed_in', '1') === '1';
    }

    public function tracksAdmin(): bool
    {
        return Setting::get('ga_track_admin', '0') === '1';
    }

    /**
     * Shared Inertia prop for gtag.js (null when off). Only non-personal values.
     *
     * @return array{measurement_id: string, debug: bool, track_signed_in: bool, track_admin: bool, respect_dnt: bool, user_id: string|null, user_properties: array<string, string>}|null
     */
    public function sharedPayload(?User $user, ?string $organizationType = null): ?array
    {
        if (! $this->webActive()) {
            return null;
        }

        return [
            'measurement_id' => (string) $this->webMeasurementId(),
            'debug' => Setting::get('ga_debug', '0') === '1',
            'track_signed_in' => $this->tracksSignedInAreas(),
            'track_admin' => $this->tracksAdmin(),
            'respect_dnt' => Setting::get('ga_respect_dnt', '1') === '1',
            'user_id' => $user ? $this->userId($user) : null,
            'user_properties' => $this->userProperties($user, $organizationType),
        ];
    }

    /**
     * Values for Admin, Settings, Google Analytics. The API secret is reported only as present.
     *
     * @return array<string, mixed>
     */
    public function adminPayload(): array
    {
        return [
            'enabled' => $this->isEnabled(),
            'measurement_id' => (string) Setting::get('ga_measurement_id', ''),
            'track_signed_in' => $this->tracksSignedInAreas(),
            'track_admin' => $this->tracksAdmin(),
            'send_user_id' => Setting::get('ga_send_user_id', '0') === '1',
            'respect_dnt' => Setting::get('ga_respect_dnt', '1') === '1',
            'debug' => Setting::get('ga_debug', '0') === '1',
            'app_enabled' => Setting::get('ga_app_enabled', '0') === '1',
            'app_measurement_id' => (string) Setting::get('ga_app_measurement_id', ''),
            'has_api_secret' => $this->apiSecret() !== null,
            'web_active' => $this->webActive(),
            'app_active' => $this->appActive(),
            'queue' => config('queue.default'),
            'events' => collect(config('analytics.google.events', []))->pluck('event')->unique()->sort()->values(),
        ];
    }

    /** A stable pseudonymous ID (HMAC of the user ID), only when the admin allows it. Never the email or name. */
    public function userId(User $user): ?string
    {
        if (Setting::get('ga_send_user_id', '0') !== '1') {
            return null;
        }

        return substr(hash_hmac('sha256', 'ga-user:'.$user->id, (string) config('app.key')), 0, 32);
    }

    /** @return array<string, string> */
    public function userProperties(?User $user, ?string $organizationType = null): array
    {
        return array_filter([
            'account_type' => $user ? $user->account_type->value : 'guest',
            'ui_language' => app()->getLocale(),
            'organization_type' => $organizationType,
        ], fn ($value) => filled($value));
    }

    /** Queue an event for this request (sent once per name, so a listener and a route map never double count). */
    public function record(string $name, array $params = []): void
    {
        if (! $this->isValidEventName($name) || $this->has($name)) {
            return;
        }

        $this->pending[] = ['id' => Str::random(12), 'name' => $name, 'params' => $this->sanitizeParams($params)];
    }

    public function has(string $name): bool
    {
        return collect($this->pending)->contains('name', $name);
    }

    /** @return list<array{id: string, name: string, params: array<string, string|int|float>}> */
    public function pull(): array
    {
        $events = $this->pending;
        $this->pending = [];

        return $events;
    }

    /** True when this route is worth tracking at all (not ignored, not the admin panel unless allowed). */
    public function tracksRoute(?string $routeName): bool
    {
        if ($routeName === null) {
            return false;
        }

        $name = $this->webName($routeName);

        if (str_starts_with($name, 'admin.') && ! $this->tracksAdmin()) {
            return false;
        }

        return ! Str::is(config('analytics.google.ignore', []), $name) && ! Str::is(config('analytics.google.ignore', []), $routeName);
    }

    /** Record the event mapped to this route in config/analytics.php, or action_complete when unmapped. */
    public function recordRoute(Request $request): void
    {
        $routeName = $request->route()?->getName();

        if (! $this->tracksRoute($routeName)) {
            return;
        }

        $map = config('analytics.google.events', []);
        $entry = $map[$routeName] ?? $map[$this->webName($routeName)] ?? null;

        if ($entry === null) {
            $this->record('action_complete', ['action_name' => $this->webName($routeName)]);

            return;
        }

        $params = [];
        foreach ($entry['params'] ?? [] as $key => $source) {
            $params[$key] = $this->resolveParam($request, (string) $source);
        }

        $this->record($entry['event'], $params);
    }

    /**
     * Send events from a mobile API request through the Measurement Protocol (queued).
     * Needs the app's X-Analytics-Client-Id header; without it nothing is sent.
     *
     * @param  list<array{name: string, params: array<string, mixed>}>  $events
     */
    public function dispatchFromApi(Request $request, array $events, ?User $user = null): void
    {
        $clientId = (string) $request->header('X-Analytics-Client-Id', '');

        if ($events === [] || ! $this->appActive() || ! preg_match('/^[A-Za-z0-9.\-]{8,64}$/', $clientId)) {
            return;
        }

        $sessionId = (string) $request->header('X-Analytics-Session-Id', '');
        $common = array_filter([
            'session_id' => ctype_digit($sessionId) ? $sessionId : null,
            'engagement_time_msec' => 100,
            'platform' => in_array($request->header('X-App-Platform'), ['ios', 'android', 'web'], true) ? $request->header('X-App-Platform') : 'app',
            'app_version' => Str::limit((string) $request->header('X-App-Version', ''), 20, ''),
        ], fn ($value) => filled($value));

        $user ??= $request->user('sanctum');
        $payload = array_filter([
            'client_id' => $clientId,
            'user_id' => $user ? $this->userId($user) : null,
            'timestamp_micros' => (int) (microtime(true) * 1_000_000),
            'user_properties' => collect($this->userProperties($user))->map(fn ($value) => ['value' => $value])->all(),
            'events' => collect($events)->take(25)->map(fn (array $event) => [
                'name' => $event['name'],
                'params' => $this->sanitizeParams([...$common, ...$event['params']]),
            ])->values()->all(),
        ], fn ($value) => $value !== null && $value !== []);

        SendGoogleAnalyticsEvents::dispatch((string) $this->appMeasurementId(), $payload);
    }

    /**
     * Admin "Send test event": validates the payload on GA's debug endpoint, then sends one real event.
     * GA never reports a wrong measurement ID or API secret, so the admin checks Realtime/DebugView.
     *
     * @return array{ok: bool, message: string}
     */
    public function sendTest(): array
    {
        $measurementId = $this->appMeasurementId();
        $secret = $this->apiSecret();

        if ($measurementId === null || $secret === null) {
            return ['ok' => false, 'message' => __('Save a measurement ID and a Measurement Protocol API secret first.')];
        }

        $payload = [
            'client_id' => 'admin-test.'.now()->timestamp,
            'events' => [['name' => 'admin_test_event', 'params' => ['debug_mode' => 1, 'engagement_time_msec' => 100, 'source' => 'admin_settings']]],
        ];
        $query = http_build_query(['measurement_id' => $measurementId, 'api_secret' => $secret]);

        try {
            $check = Http::timeout(10)->asJson()->post(config('analytics.google.debug_endpoint').'?'.$query, $payload);
            $messages = collect($check->json('validationMessages', []))->pluck('description')->filter()->implode(' ');

            if (! $check->successful() || $messages !== '') {
                return ['ok' => false, 'message' => __('Google rejected the test event: :reason', ['reason' => $messages ?: 'HTTP '.$check->status()])];
            }

            $sent = Http::timeout(10)->asJson()->post(config('analytics.google.endpoint').'?'.$query, $payload);
        } catch (Throwable $e) {
            report($e);

            return ['ok' => false, 'message' => __('Could not reach Google Analytics from the server: :reason', ['reason' => Str::limit($e->getMessage(), 120)])];
        }

        return $sent->successful()
            ? ['ok' => true, 'message' => __('Test event "admin_test_event" sent to :id. Open Google Analytics, Admin, DebugView (or Reports, Realtime) to see it within a minute. If it never shows, the measurement ID or API secret is wrong.', ['id' => $measurementId])]
            : ['ok' => false, 'message' => __('Google Analytics answered HTTP :status.', ['status' => $sent->status()])];
    }

    public function isValidEventName(string $name): bool
    {
        return preg_match(self::NamePattern, $name) === 1
            && ! in_array($name, self::ReservedEvents, true)
            && ! Str::startsWith($name, self::ReservedPrefixes);
    }

    /**
     * Keep at most 25 params with valid names and scalar values; strings cut to 100 characters.
     *
     * @return array<string, string|int|float>
     */
    public function sanitizeParams(array $params): array
    {
        return collect($params)
            ->filter(fn ($value, $key) => is_string($key) && preg_match(self::NamePattern, $key) && ! Str::startsWith($key, ['ga_', 'google_', 'firebase_']))
            ->filter(fn ($value) => is_scalar($value) && $value !== '')
            ->map(fn ($value) => match (true) {
                is_bool($value) => (int) $value,
                is_string($value) => Str::limit($value, self::MaxValueLength, ''),
                default => $value,
            })
            ->take(self::MaxParams)
            ->all();
    }

    /** api.v1.web.cases.store → cases.store (bridged mobile routes share the web map). */
    private function webName(string $routeName): string
    {
        return Str::after($routeName, 'api.v1.web.');
    }

    private function resolveParam(Request $request, string $source): string|int|float|null
    {
        if (str_starts_with($source, 'route:')) {
            $value = $request->route(substr($source, 6));

            return is_object($value) && method_exists($value, 'getRouteKey') ? (string) $value->getRouteKey() : (is_scalar($value) ? (string) $value : null);
        }

        if (str_starts_with($source, 'input:')) {
            $value = $request->input(substr($source, 6));

            return is_scalar($value) ? (string) $value : null;
        }

        return $source;
    }
}
