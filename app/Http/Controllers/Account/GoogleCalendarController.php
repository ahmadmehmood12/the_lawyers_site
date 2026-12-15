<?php

namespace App\Http\Controllers\Account;

use App\Http\Controllers\Controller;
use App\Services\Google\GoogleCalendar;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\RedirectResponse as SymfonyRedirect;
use Throwable;

/**
 * Connecting Google Calendar + Meet (docs/Features/Google-Calendar.md).
 *  - A lawyer or staff member connects their own Google account from Account settings.
 *  - An admin (settings.manage) connects the platform account used for lawyers who have not connected.
 * Both come back to one callback; the purpose is kept in the session and checked again there.
 */
class GoogleCalendarController extends Controller
{
    public function __construct(private GoogleCalendar $calendar) {}

    public function connect(Request $request): SymfonyRedirect|RedirectResponse
    {
        abort_unless($this->calendar->isEnabled(), 404);
        abort_if($request->user()->isClient(), 403);

        return $this->calendar->redirect('user');
    }

    public function connectPlatform(): SymfonyRedirect|RedirectResponse
    {
        if (! $this->calendar->hasCredentials()) {
            return back()->with('error', __('Save the Google client ID and secret first.'));
        }

        return $this->calendar->redirect('platform');
    }

    public function callback(Request $request): RedirectResponse
    {
        $purpose = $request->session()->pull('google_calendar_purpose');
        $platform = $purpose === 'platform' && $request->user()->can('settings.manage');
        $back = $platform ? redirect()->route('admin.settings.edit', ['tab' => 'signin']) : redirect()->route('account.edit');

        if (! in_array($purpose, ['user', 'platform'], true) || ! $this->calendar->hasCredentials()) {
            return $back->with('error', __('Google Calendar connection did not start here. Please try again.'));
        }

        try {
            $grant = $this->calendar->finish();
        } catch (Throwable $e) {
            report($e);

            return $back->with('error', $e instanceof \RuntimeException ? $e->getMessage() : __('Google did not finish the connection. Please try again.'));
        }

        if ($platform) {
            $this->calendar->connectPlatform($grant);
            activity('admin')->causedBy($request->user())->withProperties(['email' => $grant['email']])->log('google_calendar_platform_connected');

            return $back->with('success', __('Platform Google Calendar connected: :email', ['email' => $grant['email']]));
        }

        abort_if($request->user()->isClient(), 403);
        $this->calendar->connectUser($request->user(), $grant);
        activity('account')->causedBy($request->user())->withProperties(['email' => $grant['email']])->log('google_calendar_connected');

        return $back->with('success', __('Google Calendar connected: :email. Confirmed appointments will be added to it with a Google Meet link for online ones.', ['email' => $grant['email']]));
    }

    public function disconnect(Request $request): RedirectResponse
    {
        $this->calendar->disconnectUser($request->user());
        activity('account')->causedBy($request->user())->log('google_calendar_disconnected');

        return back()->with('success', __('Google Calendar disconnected. New appointments will no longer be added to it.'));
    }

    public function disconnectPlatform(Request $request): RedirectResponse
    {
        $this->calendar->disconnectPlatform();
        activity('admin')->causedBy($request->user())->log('google_calendar_platform_disconnected');

        return back()->with('success', __('Platform Google Calendar disconnected.'));
    }
}
