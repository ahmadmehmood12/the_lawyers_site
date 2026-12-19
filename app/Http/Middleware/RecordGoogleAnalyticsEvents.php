<?php

namespace App\Http\Middleware;

use App\Services\Analytics\GoogleAnalytics;
use Closure;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Symfony\Component\HttpFoundation\Response;

/**
 * Turns a successful submit into a GA4 event (config/analytics.php "google.events") and delivers every event
 * collected during the request (docs/Features/Google-Analytics.md):
 *  - mobile API (api/v1/*): sent from the server through the Measurement Protocol (queued);
 *  - web JSON calls (postJson): an X-Analytics-Events header the browser forwards to gtag;
 *  - web pages and redirects: Inertia flash "ga", which is never replayed from browser history.
 * Success = a redirect that flashed no validation errors / error message, or any 2xx answer.
 */
class RecordGoogleAnalyticsEvents
{
    /**
     * @param  Closure(Request): (Response)  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);
        $analytics = app(GoogleAnalytics::class);
        $isApi = $request->is('api/*');

        if ($isApi ? ! $analytics->appActive() : ! $analytics->webActive()) {
            $analytics->pull();

            return $response;
        }

        if (! $request->isMethodSafe() && $this->succeeded($request, $response)) {
            $analytics->recordRoute($request);
        }

        $events = $analytics->pull();

        if ($events === []) {
            return $response;
        }

        if ($isApi) {
            $analytics->dispatchFromApi($request, $events);
        } elseif ($request->expectsJson() && ! $request->header('X-Inertia')) {
            $response->headers->set('X-Analytics-Events', base64_encode((string) json_encode($events)));
        } elseif ($request->hasSession()) {
            Inertia::flash('ga', [...(Inertia::getFlashed($request)['ga'] ?? []), ...$events]);
        }

        return $response;
    }

    private function succeeded(Request $request, Response $response): bool
    {
        if ($response->isRedirection()) {
            $flashedNow = $request->hasSession() ? (array) $request->session()->get('_flash.new', []) : [];

            return ! in_array('errors', $flashedNow, true) && ! in_array('error', $flashedNow, true);
        }

        return $response->isSuccessful();
    }
}
