<?php

namespace App\Jobs;

use App\Services\Analytics\GoogleAnalytics;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Http;
use RuntimeException;

/**
 * Posts mobile-app events to the GA4 Measurement Protocol (docs/Features/Google-Analytics.md).
 * Queued so a slow Google never delays the app. The API secret is read when the job runs,
 * so it is never written into the jobs table.
 */
class SendGoogleAnalyticsEvents implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    /** @var list<int> */
    public array $backoff = [30, 120];

    /**
     * @param  array<string, mixed>  $payload  Measurement Protocol body (client_id, user_id, events…).
     */
    public function __construct(public string $measurementId, public array $payload) {}

    public function handle(GoogleAnalytics $analytics): void
    {
        $secret = $analytics->apiSecret();

        if (! $analytics->appActive() || $secret === null) {
            return;
        }

        $response = Http::timeout(10)->asJson()->post(config('analytics.google.endpoint').'?'.http_build_query([
            'measurement_id' => $this->measurementId,
            'api_secret' => $secret,
        ]), $this->payload);

        if ($response->serverError()) {
            throw new RuntimeException('Google Analytics Measurement Protocol answered HTTP '.$response->status());
        }
    }
}
