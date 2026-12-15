<?php

namespace App\Services\Google;

use App\Enums\AppointmentStatus;
use App\Models\Appointment;
use App\Models\Setting;
use App\Models\User;
use App\Notifications\PlatformNotification;
use App\Services\Auth\GoogleSignIn;
use Illuminate\Http\Client\RequestException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Laravel\Socialite\Facades\Socialite;
use RuntimeException;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Throwable;

/**
 * Google Calendar + Google Meet for appointments and consultations (docs/Features/Google-Calendar.md).
 *
 *  - The admin switches it on in Admin, Settings, Sign-in page and Google. It uses the same Google OAuth client
 *    (client ID + secret) as "Continue with Google"; the admin adds this feature's redirect URI in Google Cloud.
 *  - Each lawyer connects their own Google account once (Account settings). Their confirmed appointments go on
 *    their own calendar, so they host the Meet and can admit the client. Lawyers who have not connected fall back
 *    to the platform Google account the admin connected (the lawyer is then invited as a guest).
 *  - A confirmed appointment becomes an event with the client invited (Google emails the invitation). Online
 *    appointments without a link of the lawyer's own get a Google Meet link, saved as the meeting link, so the
 *    confirmation email and WhatsApp carry it. Cancelling or declining removes the event.
 *  - Calls are synchronous with short timeouts and never block the booking: failures are logged and skipped.
 */
class GoogleCalendar
{
    public const Scope = 'https://www.googleapis.com/auth/calendar.events';

    private const TokenUrl = 'https://oauth2.googleapis.com/token';

    private const RevokeUrl = 'https://oauth2.googleapis.com/revoke';

    private const EventsUrl = 'https://www.googleapis.com/calendar/v3/calendars/primary/events';

    public function __construct(private GoogleSignIn $google) {}

    /** Switched on by the admin and the Google OAuth client is saved. */
    public function isEnabled(): bool
    {
        return Setting::get('google_calendar_enabled', '0') === '1' && $this->hasCredentials();
    }

    public function hasCredentials(): bool
    {
        return filled($this->google->clientId()) && filled($this->google->clientSecret());
    }

    /** The exact address to add under "Authorized redirect URIs" in Google Cloud for this feature. */
    public function redirectUrl(): string
    {
        return route('google-calendar.callback');
    }

    /**
     * Sends the browser to Google's consent screen asking for calendar access with offline (refresh token) access.
     *
     * @param  'user'|'platform'  $purpose
     */
    public function redirect(string $purpose): RedirectResponse
    {
        session(['google_calendar_purpose' => $purpose]);
        $this->configure();

        return Socialite::driver('google')
            ->scopes([self::Scope])
            ->with(['access_type' => 'offline', 'prompt' => 'consent', 'include_granted_scopes' => 'true'])
            ->redirect();
    }

    /**
     * Completes the consent on the callback: the Google account's email and its refresh token.
     *
     * @return array{email: string, refresh_token: string}
     */
    public function finish(): array
    {
        $this->configure();
        $account = Socialite::driver('google')->user();

        if (! in_array(self::Scope, (array) $account->approvedScopes, true)) {
            throw new RuntimeException(__('Calendar access was not allowed. Please try again and tick “See, edit, share and delete all of your calendar events”.'));
        }

        if (blank($account->refreshToken)) {
            throw new RuntimeException(__('Google did not give lasting access. Remove this app from your Google account’s third-party access, then connect again.'));
        }

        return ['email' => (string) $account->getEmail(), 'refresh_token' => (string) $account->refreshToken];
    }

    /** @param  array{email: string, refresh_token: string}  $grant */
    public function connectUser(User $user, array $grant): void
    {
        $user->forceFill(['google_calendar_email' => $grant['email'], 'google_calendar_token' => $grant['refresh_token'], 'google_calendar_connected_at' => now()])->save();
        Cache::forget($this->cacheKey($user));
    }

    public function disconnectUser(User $user): void
    {
        $this->revoke($user->google_calendar_token);
        $user->forceFill(['google_calendar_email' => null, 'google_calendar_token' => null, 'google_calendar_connected_at' => null])->save();
        Cache::forget($this->cacheKey($user));
    }

    /** @param  array{email: string, refresh_token: string}  $grant */
    public function connectPlatform(array $grant): void
    {
        Setting::put('google_calendar_platform_email', $grant['email']);
        Setting::putSecret('google_calendar_platform_token', $grant['refresh_token']);
        Setting::put('google_calendar_platform_connected_at', now()->toIso8601String());
        Cache::forget($this->cacheKey(null));
    }

    public function disconnectPlatform(): void
    {
        $this->revoke(Setting::getSecret('google_calendar_platform_token'));
        Setting::put('google_calendar_platform_email', null);
        Setting::putSecret('google_calendar_platform_token', null);
        Setting::put('google_calendar_platform_connected_at', null);
        Cache::forget($this->cacheKey(null));
    }

    /** @return array{connected: bool, email: ?string, connected_at: ?string} */
    public function platformStatus(): array
    {
        return [
            'connected' => filled(Setting::getSecret('google_calendar_platform_token')),
            'email' => Setting::get('google_calendar_platform_email'),
            'connected_at' => Setting::get('google_calendar_platform_connected_at'),
        ];
    }

    /**
     * Puts a confirmed appointment on Google Calendar (with a Meet link when it is online and has no link yet),
     * or removes the event of a cancelled / declined one. Never throws.
     */
    public function syncAppointment(Appointment $appointment): void
    {
        if (! $this->isEnabled()) {
            return;
        }

        try {
            if ($appointment->status === AppointmentStatus::Confirmed) {
                $this->upsert($appointment);
            } elseif (in_array($appointment->status, [AppointmentStatus::Cancelled, AppointmentStatus::Declined], true) && $appointment->google_event_id) {
                $this->remove($appointment);
            }
        } catch (Throwable $e) {
            Log::warning('Google Calendar sync failed', ['appointment' => $appointment->id, 'error' => $e->getMessage()]);
        }
    }

    private function upsert(Appointment $appointment): void
    {
        $appointment->loadMissing(['lawyer', 'client', 'organization']);
        $owner = $appointment->google_event_id ? $this->storedOwner($appointment) : $this->ownerFor($appointment);

        if ($owner === null) {
            return;
        }

        $wantsMeet = $appointment->isOnline() && blank($appointment->meeting_link);
        $body = $this->eventBody($appointment, $owner['user'] === null, $wantsMeet);
        $request = Http::withToken($this->accessToken($owner['user'], $owner['refresh']))->acceptJson()->timeout(12);
        $query = '?conferenceDataVersion=1&sendUpdates=all';

        $response = $appointment->google_event_id
            ? $request->patch(self::EventsUrl.'/'.rawurlencode($appointment->google_event_id).$query, $body)
            : $request->post(self::EventsUrl.$query, $body);
        $response->throw();

        $meet = $response->json('hangoutLink') ?: collect((array) $response->json('conferenceData.entryPoints'))->firstWhere('entryPointType', 'video')['uri'] ?? null;
        $appointment->forceFill([
            'google_event_id' => (string) $response->json('id'),
            'google_calendar_user_id' => $owner['user']?->id,
            'meeting_link' => $wantsMeet && $meet ? $meet : $appointment->meeting_link,
        ])->saveQuietly();
    }

    private function remove(Appointment $appointment): void
    {
        $owner = $this->storedOwner($appointment);

        if ($owner !== null) {
            $response = Http::withToken($this->accessToken($owner['user'], $owner['refresh']))->acceptJson()->timeout(12)
                ->delete(self::EventsUrl.'/'.rawurlencode((string) $appointment->google_event_id).'?sendUpdates=all');

            // 404 / 410: already gone from the calendar.
            if ($response->failed() && ! in_array($response->status(), [404, 410], true)) {
                $response->throw();
            }
        }

        $appointment->forceFill(['google_event_id' => null])->saveQuietly();
    }

    /**
     * The calendar for a new event: the lawyer's own when connected, else the platform account, else none.
     *
     * @return array{user: ?User, refresh: string}|null
     */
    private function ownerFor(Appointment $appointment): ?array
    {
        $lawyer = $appointment->lawyer;

        if ($lawyer && filled($lawyer->google_calendar_token)) {
            return ['user' => $lawyer, 'refresh' => $lawyer->google_calendar_token];
        }

        $platform = Setting::getSecret('google_calendar_platform_token');

        return filled($platform) ? ['user' => null, 'refresh' => $platform] : null;
    }

    /**
     * The calendar that already holds this appointment's event.
     *
     * @return array{user: ?User, refresh: string}|null
     */
    private function storedOwner(Appointment $appointment): ?array
    {
        if ($appointment->google_calendar_user_id) {
            $user = $appointment->googleCalendarUser;

            return $user && filled($user->google_calendar_token) ? ['user' => $user, 'refresh' => $user->google_calendar_token] : null;
        }

        $platform = Setting::getSecret('google_calendar_platform_token');

        return filled($platform) ? ['user' => null, 'refresh' => $platform] : null;
    }

    /** @return array<string, mixed> */
    private function eventBody(Appointment $appointment, bool $onPlatformCalendar, bool $wantsMeet): array
    {
        $site = PlatformNotification::siteName();
        $client = $appointment->client?->name ?? $appointment->contact_name;
        $clientEmail = $appointment->client?->email ?? $appointment->contact_email;
        $kind = $appointment->kind === 'consultation' ? __('Consultation') : __('Appointment');
        $timezone = (string) config('app.timezone');

        $attendees = array_values(array_filter([
            filled($clientEmail) ? ['email' => $clientEmail, 'displayName' => $client] : null,
            // On the platform calendar the lawyer is a guest; on their own calendar they are the organizer.
            $onPlatformCalendar && filled($appointment->lawyer?->email) ? ['email' => $appointment->lawyer->email, 'displayName' => $appointment->lawyer->name] : null,
        ]));

        $body = [
            'summary' => "{$kind}: {$client} · {$appointment->lawyer?->name}",
            'description' => implode("\n", array_filter([
                __('Booked through :site.', ['site' => $site]),
                __('Lawyer').': '.$appointment->lawyer?->name,
                __('Client').': '.$client,
                __('Type').': '.($appointment->isOnline() ? __('Online') : __('In person')),
                __('Booking no.').' '.str_pad((string) $appointment->id, 6, '0', STR_PAD_LEFT),
            ])),
            'location' => $appointment->isOnline() ? ($appointment->meeting_link ?: null) : $appointment->chamberAddress(),
            'start' => ['dateTime' => $appointment->starts_at->copy()->toRfc3339String(), 'timeZone' => $timezone],
            'end' => ['dateTime' => ($appointment->ends_at ?? $appointment->starts_at->copy()->addMinutes(30))->toRfc3339String(), 'timeZone' => $timezone],
            'attendees' => $attendees,
            'guestsCanModify' => false,
            'reminders' => ['useDefault' => true],
        ];

        if ($wantsMeet) {
            $body['conferenceData'] = ['createRequest' => [
                'requestId' => 'appointment-'.$appointment->id.'-'.Str::lower(Str::random(10)),
                'conferenceSolutionKey' => ['type' => 'hangoutsMeet'],
            ]];
        }

        return $body;
    }

    /** A short-lived access token from the refresh token (cached encrypted until shortly before it expires). */
    private function accessToken(?User $owner, string $refreshToken): string
    {
        $key = $this->cacheKey($owner);

        if ($cached = Cache::get($key)) {
            return Crypt::decryptString($cached);
        }

        $response = Http::asForm()->acceptJson()->timeout(10)->post(self::TokenUrl, [
            'client_id' => $this->google->clientId(),
            'client_secret' => $this->google->clientSecret(),
            'refresh_token' => $refreshToken,
            'grant_type' => 'refresh_token',
        ]);

        // The person removed access in their Google account (or the token expired): forget the connection.
        if ($response->json('error') === 'invalid_grant') {
            $owner ? $owner->forceFill(['google_calendar_token' => null, 'google_calendar_connected_at' => null])->save() : Setting::putSecret('google_calendar_platform_token', null);

            throw new RuntimeException('Google Calendar access was revoked; the connection was removed.');
        }

        try {
            $response->throw();
        } catch (RequestException $e) {
            throw new RuntimeException('Google token refresh failed: '.$response->status());
        }

        $token = (string) $response->json('access_token');
        Cache::put($key, Crypt::encryptString($token), Carbon::now()->addSeconds(max(60, (int) $response->json('expires_in', 3600) - 120)));

        return $token;
    }

    private function revoke(?string $refreshToken): void
    {
        if (blank($refreshToken)) {
            return;
        }

        rescue(fn () => Http::asForm()->timeout(8)->post(self::RevokeUrl, ['token' => $refreshToken]), null, false);
    }

    private function cacheKey(?User $owner): string
    {
        return 'google-calendar-access:'.($owner?->id ?? 'platform');
    }

    /** Points Socialite at the shared Google OAuth client with this feature's redirect address. */
    private function configure(): void
    {
        config(['services.google' => [
            'client_id' => $this->google->clientId(),
            'client_secret' => $this->google->clientSecret(),
            'redirect' => $this->redirectUrl(),
        ]]);
    }
}
