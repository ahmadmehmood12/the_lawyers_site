<?php

namespace App\Http\Requests\Api;

use App\Services\Analytics\GoogleAnalytics;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

/**
 * A batch of mobile-app events for Google Analytics (screen views, app open, taps).
 * Same naming rules as GA4: 1–40 characters, letters, digits and underscores, starting with a letter, not reserved.
 */
class StoreAnalyticsEventsRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'events' => ['required', 'array', 'min:1', 'max:25'],
            'events.*.name' => ['required', 'string', 'regex:'.GoogleAnalytics::NamePattern],
            'events.*.params' => ['nullable', 'array', 'max:25'],
        ];
    }

    /**
     * @return array<int, callable(Validator): void>
     */
    public function after(): array
    {
        return [
            function (Validator $validator): void {
                $analytics = app(GoogleAnalytics::class);
                foreach ((array) $this->input('events', []) as $index => $event) {
                    if (is_array($event) && is_string($event['name'] ?? null) && ! $analytics->isValidEventName($event['name'])) {
                        $validator->errors()->add("events.{$index}.name", __('This event name is reserved by Google Analytics.'));
                    }
                }
            },
        ];
    }

    /**
     * @return list<array{name: string, params: array<string, mixed>}>
     */
    public function events(): array
    {
        return collect($this->validated('events'))
            ->map(fn (array $event) => ['name' => (string) $event['name'], 'params' => (array) ($event['params'] ?? [])])
            ->values()
            ->all();
    }
}
