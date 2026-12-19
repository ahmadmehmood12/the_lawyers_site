<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Setting;
use App\Services\Analytics\GoogleAnalytics;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * Admin, Settings, Google Analytics (docs/Features/Google-Analytics.md): measurement IDs, what is tracked,
 * and the Measurement Protocol API secret for the mobile app (encrypted, never sent back to the browser).
 */
class GoogleAnalyticsController extends Controller
{
    public function update(Request $request): RedirectResponse
    {
        $flag = ['required', Rule::in(['0', '1'])];
        $request->merge([
            'measurement_id' => strtoupper(trim((string) $request->input('measurement_id'))),
            'app_measurement_id' => strtoupper(trim((string) $request->input('app_measurement_id'))),
        ]);
        $validated = $request->validate([
            'enabled' => $flag,
            'measurement_id' => ['nullable', 'required_if:enabled,1', 'regex:'.GoogleAnalytics::MeasurementIdPattern],
            'track_signed_in' => $flag,
            'track_admin' => $flag,
            'send_user_id' => $flag,
            'respect_dnt' => $flag,
            'debug' => $flag,
            'app_enabled' => $flag,
            'app_measurement_id' => ['nullable', 'regex:'.GoogleAnalytics::MeasurementIdPattern],
            'api_secret' => ['nullable', 'string', 'max:100', 'regex:/^[A-Za-z0-9_\-]+$/'],
            'clear_api_secret' => ['boolean'],
        ], [
            'measurement_id.regex' => __('A GA4 measurement ID looks like G-ABC123XYZ9.'),
            'app_measurement_id.regex' => __('A GA4 measurement ID looks like G-ABC123XYZ9.'),
            'measurement_id.required_if' => __('Enter the measurement ID before switching Google Analytics on.'),
        ]);

        if ($validated['app_enabled'] === '1' && ! filled($validated['api_secret'] ?? null) && ($request->boolean('clear_api_secret') || ! Setting::hasSecret('ga_api_secret'))) {
            return back()->withErrors(['api_secret' => __('The mobile app needs a Measurement Protocol API secret.')]);
        }

        Setting::put('ga_enabled', $validated['enabled']);
        Setting::put('ga_measurement_id', $validated['measurement_id'] ?: null);
        Setting::put('ga_app_measurement_id', $validated['app_measurement_id'] ?: null);
        foreach (['track_signed_in', 'track_admin', 'send_user_id', 'respect_dnt', 'debug', 'app_enabled'] as $key) {
            Setting::put('ga_'.$key, $validated[$key]);
        }

        if ($request->boolean('clear_api_secret')) {
            Setting::putSecret('ga_api_secret', null);
        } elseif (filled($validated['api_secret'] ?? null)) {
            Setting::putSecret('ga_api_secret', trim($validated['api_secret']));
        }

        activity('admin')->causedBy($request->user())->withProperties(collect($validated)->except('api_secret')->all())->log('google_analytics_settings_changed');

        return back()->with('success', __('Google Analytics settings saved.'));
    }

    /** Sends one "admin_test_event" through the Measurement Protocol and reports Google's answer. */
    public function test(GoogleAnalytics $analytics): RedirectResponse
    {
        $result = $analytics->sendTest();

        return back()->with($result['ok'] ? 'success' : 'error', $result['message']);
    }
}
