<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Requests\Api\StoreAnalyticsEventsRequest;
use App\Services\Analytics\GoogleAnalytics;
use Illuminate\Http\JsonResponse;

/**
 * Mobile-app events for Google Analytics (docs/Features/Google-Analytics.md). The app sends screen views and
 * taps here; the server forwards them through the GA4 Measurement Protocol (queued), so the API secret never
 * ships inside the app. Actions such as "case created" need no call: the API middleware sends those itself.
 */
class AnalyticsEventController extends ApiController
{
    public function store(StoreAnalyticsEventsRequest $request, GoogleAnalytics $analytics): JsonResponse
    {
        $active = $analytics->appActive();

        if ($active) {
            $analytics->dispatchFromApi($request, $request->events());
        }

        return $this->success(['accepted' => $active ? count($request->events()) : 0, 'enabled' => $active], $active ? 'Accepted' : 'Analytics is off', 202);
    }
}
