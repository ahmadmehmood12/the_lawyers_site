<?php

namespace App\Services\Notifications;

use App\Enums\DeliveryStatus;
use App\Enums\NotificationChannel;
use App\Models\NotificationDelivery;
use App\Models\User;
use App\Models\WhatsAppTemplate;
use App\Notifications\Channels\PushChannel;
use App\Notifications\PlatformNotification;
use App\Notifications\TestNotification;
use App\Services\Mail\MailSettings;
use App\Services\Mobile\MobileAppConfig;
use App\Services\WhatsApp\SecretRedactor;
use App\Services\WhatsApp\WhatsAppClient;
use App\Support\Notifications\NotificationPlaceholders;
use App\Support\Notifications\NotificationTemplateRegistry;
use App\Support\Notifications\TemplateText;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;
use Throwable;

/**
 * Admin test sends (docs/Features/Notifications-Guide.md#testing). Everything is sent at once, not queued,
 * so the admin sees the real outcome: in-app, email and push go through the same notification channels as
 * real alerts; WhatsApp goes straight to the chosen provider (no consent or template-status checks, the
 * admin types the number) and is logged in notification_deliveries with event "test".
 */
class NotificationTester
{
    /** Channels the "test all" button can send, in display order. */
    public const CHANNELS = ['in_app', 'email', 'push', 'whatsapp'];

    public function __construct(private WhatsAppClient $whatsApp, private MobileAppConfig $mobile, private MailSettings $mail) {}

    /**
     * What the admin test panels need to know about the admin and the platform.
     *
     * @return array{email: string, phone: string, has_device: bool, device_platform: ?string, push_on: bool, whatsapp_ready: bool, whatsapp_provider: string, mailer: string, templates: list<array{id: int, label: string}>}
     */
    public function adminPayload(User $admin): array
    {
        return [
            'email' => (string) $admin->email,
            'phone' => (string) $admin->phone,
            'has_device' => filled($admin->fcm_token),
            'device_platform' => $admin->fcm_platform,
            'push_on' => filled($admin->fcm_token) && $this->mobile->canPush((string) $admin->fcm_token),
            'whatsapp_ready' => $this->whatsApp->isConfigured(),
            'whatsapp_provider' => $this->whatsApp->provider()->label(),
            'mailer' => (string) config('mail.default'),
            'templates' => WhatsAppTemplate::query()->orderBy('key')->orderBy('language')->get(['id', 'key', 'language', 'status'])
                ->map(fn (WhatsAppTemplate $t) => ['id' => $t->id, 'label' => "{$t->key} ({$t->language}, {$t->status})"])->values()->all(),
        ];
    }

    /**
     * One message through one WhatsApp provider (active or not), to a number the admin typed.
     * Without a template: Green-API sends a plain test text; Meta sends its built-in "hello_world"
     * template, because Meta only allows approved templates for business-initiated messages. $variables
     * (in Meta's order) come from the template editor's sample values.
     *
     * @param  list<string>|null  $variables
     * @return array{ok: bool, message: string}
     */
    public function whatsApp(User $admin, string $providerKey, string $phone, ?WhatsAppTemplate $template = null, ?array $variables = null): array
    {
        $provider = $this->whatsApp->provider($providerKey);
        $to = self::normalizePhone($phone);

        if ($to === null) {
            return ['ok' => false, 'message' => __('Enter the WhatsApp number with the country code, for example 923001234567.')];
        }

        if (! $provider->isConfigured()) {
            return ['ok' => false, 'message' => __(':provider needs its credentials before it can send.', ['provider' => $provider->label()])];
        }

        $template ??= $this->defaultTemplate($providerKey);

        // Named bodies ({{client.name}}): sample values in Meta's order, sent in the numbered form providers expect.
        if ($template->usesNamedPlaceholders()) {
            $map = $template->variable_map ?: TemplateText::keys($template->body_preview);
            $samples = [...NotificationPlaceholders::samples(NotificationTemplateRegistry::find($template->key)['groups'] ?? ['recipient', 'platform']), 'recipient.name' => (string) $admin->name];
            $variables ??= array_map(fn (string $v) => $v === '' ? '-' : $v, TemplateText::orderedValues($map, $samples));
            $template = (clone $template)->forceFill(['body_preview' => TemplateText::numbered($template->body_preview, $map), 'variable_count' => count($map)]);
        }
        // {{1}} is the recipient's name in every template; the rest are visible sample values.
        $count = (int) $template->variable_count;
        $variables ??= $count > 0 ? array_map(fn (int $n) => $n === 1 ? (string) $admin->name : "[sample {$n}]", range(1, $count)) : [];

        $delivery = NotificationDelivery::query()->create([
            'channel' => NotificationChannel::WhatsApp, 'provider' => $provider->key(), 'event' => 'test', 'user_id' => $admin->id,
            'recipient' => $to, 'template' => $template->name, 'status' => DeliveryStatus::Queued, 'attempts' => 1,
            'dedupe_key' => 'test:wa:'.Str::uuid(),
        ]);

        try {
            $id = $provider->send($to, $template, $variables);
        } catch (Throwable $e) {
            $error = SecretRedactor::clean($e->getMessage(), []);
            $delivery->update(['status' => DeliveryStatus::Failed, 'error' => Str::limit($error, 500)]);

            return ['ok' => false, 'message' => __(':provider could not send the test: :reason', ['provider' => $provider->label(), 'reason' => Str::limit($error, 200)])];
        }

        $delivery->update(['status' => DeliveryStatus::Sent, 'provider_message_id' => $id, 'sent_at' => now()]);

        return ['ok' => true, 'message' => __(':provider accepted the test message to :to (message ID :id). Check the phone; delivery ticks appear in Admin, Notifications once the webhook is set.', ['provider' => $provider->label(), 'to' => '+'.$to, 'id' => Str::limit($id, 40)])];
    }

    /**
     * One test per chosen channel, sent now. In-app and push go to the admin's own account (push needs the
     * admin signed in to the mobile app); email to the given address; WhatsApp to the given number through
     * the active provider.
     *
     * @param  list<string>  $channels
     * @return list<array{channel: string, status: 'sent'|'skipped'|'failed', message: string}>
     */
    public function all(User $admin, array $channels, ?string $email, ?string $phone): array
    {
        $results = [];

        foreach (array_values(array_intersect(self::CHANNELS, $channels)) as $channel) {
            $results[] = ['channel' => $channel, ...match ($channel) {
                'in_app' => $this->inApp($admin),
                'email' => $this->email($admin, $email ?: (string) $admin->email),
                'push' => $this->push($admin),
                'whatsapp' => $this->whatsAppActive($admin, (string) $phone),
            }];
        }

        return $results;
    }

    /** @return array{status: string, message: string} */
    private function inApp(User $admin): array
    {
        return $this->attempt(function () use ($admin): array {
            $admin->notifyNow(new TestNotification(['database']));

            return ['status' => 'sent', 'message' => __('Added to your bell (top bar) and to the notifications list in the mobile app.')];
        });
    }

    /** @return array{status: string, message: string} */
    private function email(User $admin, string $to): array
    {
        $this->mail->apply();

        return $this->attempt(function () use ($admin, $to): array {
            $notification = new TestNotification(['mail']);
            strcasecmp($to, (string) $admin->email) === 0 ? $admin->notifyNow($notification) : Notification::route('mail', $to)->notifyNow($notification);

            return ['status' => 'sent', 'message' => config('mail.default') === 'log'
                ? __('Written to the server log only: the mailer is "log". Choose SMTP in the Email tab to deliver real email.')
                : __('Handed to the mail server for :to, in the branded layout. Check the inbox and spam folder.', ['to' => $to])];
        });
    }

    /** @return array{status: string, message: string} */
    private function push(User $admin): array
    {
        if (blank($admin->fcm_token)) {
            return ['status' => 'skipped', 'message' => __('Your account has no phone registered. Sign in to the mobile app with this account and allow notifications, then try again.')];
        }

        if (! $this->mobile->canPush((string) $admin->fcm_token)) {
            return ['status' => 'skipped', 'message' => __('Push is switched off, or Firebase (project ID and service account) is not saved. See Settings, Mobile app.')];
        }

        return $this->attempt(function () use ($admin): array {
            $admin->notifyNow(new TestNotification([PushChannel::class]));

            return blank($admin->fresh()?->fcm_token)
                ? ['status' => 'failed', 'message' => __('The push service said this phone is no longer registered, so its token was removed. Open the mobile app again to register it.')]
                : ['status' => 'sent', 'message' => __('Sent to your :platform phone. It should appear within a few seconds.', ['platform' => $admin->fcm_platform ?: __('mobile')])];
        });
    }

    /** @return array{status: string, message: string} */
    private function whatsAppActive(User $admin, string $phone): array
    {
        if (! $this->whatsApp->isEnabled()) {
            return ['status' => 'skipped', 'message' => __('WhatsApp alerts are switched off in Settings, WhatsApp.')];
        }

        $result = $this->whatsApp($admin, $this->whatsApp->activeKey(), $phone);

        return ['status' => $result['ok'] ? 'sent' : 'failed', 'message' => $result['message']];
    }

    /**
     * @param  callable(): array{status: string, message: string}  $send
     * @return array{status: string, message: string}
     */
    private function attempt(callable $send): array
    {
        try {
            return $send();
        } catch (Throwable $e) {
            report($e);

            return ['status' => 'failed', 'message' => Str::limit(SecretRedactor::clean($e->getMessage(), []), 220)];
        }
    }

    /** An unsaved template for the default test message of a provider. */
    private function defaultTemplate(string $providerKey): WhatsAppTemplate
    {
        if ($providerKey === 'meta') {
            return new WhatsAppTemplate(['name' => 'hello_world', 'language' => 'en_US', 'body_preview' => 'Hello World', 'variable_count' => 0]);
        }

        return new WhatsAppTemplate([
            'name' => 'test_message',
            'language' => 'en',
            'variable_count' => 0,
            'body_preview' => __('Test message from :site: WhatsApp alerts are connected. Sent on :time. No reply is needed.', ['site' => PlatformNotification::siteName(), 'time' => now()->format('d M Y, h:i A')]),
        ]);
    }

    /** Digits in international format: +92 300 1234567, 0092…, or Pakistani 03001234567 → 923001234567. */
    public static function normalizePhone(string $phone): ?string
    {
        $digits = preg_replace('/\D+/', '', $phone) ?? '';
        $digits = str_starts_with($digits, '00') ? substr($digits, 2) : $digits;
        $digits = strlen($digits) === 11 && str_starts_with($digits, '03') ? '92'.substr($digits, 1) : $digits;

        return preg_match('/^[1-9]\d{9,14}$/', $digits) ? $digits : null;
    }
}
