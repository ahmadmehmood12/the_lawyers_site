<?php

namespace App\Notifications\Channels;

use App\Enums\DeliveryStatus;
use App\Enums\NotificationChannel;
use App\Models\NotificationDelivery;
use App\Models\User;
use App\Models\WhatsAppTemplate;
use App\Notifications\PlatformNotification;
use App\Services\WhatsApp\SecretRedactor;
use App\Services\WhatsApp\WhatsAppClient;
use App\Services\WhatsApp\WhatsAppConsent;
use App\Support\Notifications\TemplateText;
use Illuminate\Notifications\AnonymousNotifiable;
use Illuminate\Support\Facades\Log;
use RuntimeException;
use Throwable;

/**
 * Laravel notification channel for WhatsApp, provider independent (docs/Features/WhatsApp.md).
 *
 * Every attempt is a row in notification_deliveries. The unique dedupe key (per notification and
 * recipient) makes queue retries idempotent and stops a message from going out twice when the admin
 * switches provider mid retry: once a row is sent, delivered or read, it is never sent again.
 * Consent is checked here, at send time, not only when the job was queued.
 */
class WhatsAppChannel
{
    public function __construct(private WhatsAppClient $client, private WhatsAppConsent $consent) {}

    public function send(object $notifiable, PlatformNotification $notification): void
    {
        $spec = $notification->whatsAppTemplate($notifiable);
        $to = $notifiable instanceof AnonymousNotifiable ? $notifiable->routeNotificationFor('whatsapp') : $notifiable->routeNotificationFor('WhatsApp');

        if (! $spec || ! $to) {
            return;
        }

        $locale = $notifiable instanceof User ? $notifiable->preferredLocale() : ($spec['locale'] ?? 'en');
        // A newer template (e.g. hearing_reminder_client) falls back to the older one until it is usable.
        $template = $this->client->templateFor($spec['key'], $locale)
            ?? (isset($spec['fallback_key']) ? $this->client->templateFor($spec['fallback_key'], $locale) : null);

        $delivery = NotificationDelivery::query()->firstOrCreate(
            ['dedupe_key' => $spec['dedupe'] ?? ('wa:'.$notification->id.':'.$to)],
            [
                'channel' => NotificationChannel::WhatsApp,
                'provider' => $this->client->activeKey(),
                'event' => $notification->event(),
                'subject_type' => $spec['subject']?->getMorphClass(),
                'subject_id' => $spec['subject']?->getKey(),
                'organization_id' => $spec['organization_id'] ?? null,
                'user_id' => $notifiable instanceof User ? $notifiable->id : null,
                'client_id' => $spec['client_id'] ?? null,
                'recipient' => $to,
                'template' => $template?->name,
                'status' => DeliveryStatus::Queued,
            ],
        );

        if (in_array($delivery->status, [DeliveryStatus::Sent, DeliveryStatus::Delivered, DeliveryStatus::Read, DeliveryStatus::Skipped], true)) {
            return;
        }

        $blocked = $this->consent->blockReason($notifiable, $spec, $notification->event());
        $reason = match (true) {
            $blocked !== null => $blocked,
            ! $this->client->isEnabled() => 'disabled',
            ! $this->client->isConfigured() => 'not_configured',
            $template === null => 'no_usable_template',
            default => null,
        };

        if ($reason !== null) {
            $delivery->update(['status' => DeliveryStatus::Skipped, 'error' => $reason, 'provider' => $this->client->activeKey()]);

            return;
        }

        $provider = $this->client->activeKey();
        $delivery->increment('attempts');

        try {
            [$template, $variables] = $this->prepare($template, $notification, $notifiable, $spec);
            $id = $this->client->send($to, $template, $variables, $this->document($notification, $notifiable, $template));
            $delivery->update(['status' => DeliveryStatus::Sent, 'provider' => $provider, 'template' => $template->name, 'provider_message_id' => $id, 'sent_at' => now(), 'error' => null]);
        } catch (Throwable $e) {
            $message = SecretRedactor::clean($e->getMessage(), []);
            $delivery->update(['status' => DeliveryStatus::Failed, 'provider' => $provider, 'error' => $message]);

            throw new RuntimeException($message, 0); // the queue retries with backoff; no secrets in the job log
        }
    }

    /**
     * Template and values to send. Named bodies ({{client.name}}) are filled from the notification's placeholder
     * values in Meta's order (variable_map) and handed to the provider in the numbered form it expects; older
     * numbered bodies use the notification's ordered variables as before.
     *
     * @param  array<string, mixed>  $spec
     * @return array{0: WhatsAppTemplate, 1: list<string>}
     */
    private function prepare(WhatsAppTemplate $template, PlatformNotification $notification, object $notifiable, array $spec): array
    {
        if (! $template->usesNamedPlaceholders()) {
            return [$template, array_map('strval', $spec['variables'] ?? [])];
        }

        $map = $template->variable_map ?: TemplateText::keys($template->body_preview);
        $values = TemplateText::orderedValues($map, $notification->templateValues($notifiable));
        $numbered = (clone $template)->forceFill(['body_preview' => TemplateText::numbered($template->body_preview, $map), 'variable_map' => $map]);

        return [$numbered, array_map(fn (string $v) => $v === '' ? '-' : $v, $values)];
    }

    /**
     * The notification's PDF, built only when the active provider will carry it with this template. A PDF that
     * fails to build never stops the message itself (Meta templates with a document header still need one).
     *
     * @return array{filename: string, content: string, mime: string}|null
     */
    private function document(PlatformNotification $notification, object $notifiable, WhatsAppTemplate $template): ?array
    {
        if (! $this->client->carriesDocument($template)) {
            return null;
        }

        try {
            return $notification->attachment($notifiable);
        } catch (Throwable $e) {
            Log::warning('WhatsApp PDF attachment could not be built', ['event' => $notification->event(), 'error' => $e->getMessage()]);

            return null;
        }
    }
}
