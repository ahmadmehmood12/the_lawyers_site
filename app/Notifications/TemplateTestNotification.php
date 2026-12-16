<?php

namespace App\Notifications;

use App\Models\AppNotificationTemplate;
use App\Models\EmailTemplate;
use App\Notifications\Channels\PushChannel;
use App\Support\Notifications\NotificationPlaceholders;
use App\Support\Notifications\NotificationTemplateRegistry;

/**
 * Preview and "Send test" of one template in Admin, Notifications (docs/Features/Notification-Templates.md).
 * Uses the template as drafted (saved or not) with realistic sample values instead of a real record, through
 * the same layout and channels as a real notification. Only sent when the admin presses "Send test"; opening
 * a preview renders it without sending anything.
 */
class TemplateTestNotification extends PlatformNotification
{
    public function __construct(
        public string $channel,
        public string $key,
        public ?EmailTemplate $draftEmail = null,
        public ?AppNotificationTemplate $draftApp = null,
    ) {}

    public function event(): string
    {
        return 'test';
    }

    /**
     * @return list<string|class-string>
     */
    public function via(object $notifiable): array
    {
        return [match ($this->channel) {
            'email' => 'mail',
            'push' => PushChannel::class,
            default => 'database',
        }];
    }

    public function mailTemplateKey(): string
    {
        return $this->key;
    }

    public function appTemplateKey(): string
    {
        return $this->key;
    }

    /** @return array<string, string> */
    public function templateValues(object $notifiable): array
    {
        return NotificationPlaceholders::samples(NotificationTemplateRegistry::find($this->key)['groups'] ?? ['recipient', 'platform']);
    }

    public function content(object $notifiable): array
    {
        return [
            'title' => __('Test: :event', ['event' => NotificationTemplateRegistry::find($this->key)['label'] ?? $this->key]),
            'body' => __('Sample values are used in place of real records.'),
            'url' => route('admin.notifications.index'),
            'icon' => 'bell',
        ];
    }

    public function mailData(object $notifiable): array
    {
        $samples = $this->templateValues($notifiable);
        $details = collect(NotificationPlaceholders::catalog(NotificationTemplateRegistry::find($this->key)['groups'] ?? []))
            ->reject(fn ($g) => in_array($g['key'], ['recipient', 'platform'], true))
            ->flatMap(fn ($g) => collect($g['fields'])->take(3)->mapWithKeys(fn ($f) => [$f['label'] => $samples[$f['key']] ?? '']))
            ->take(6)->all();

        return [
            'subject' => $this->content($notifiable)['title'],
            'heading' => $this->content($notifiable)['title'],
            'greeting' => __('Dear :name,', ['name' => $samples['recipient.name'] ?? '']),
            'intro' => [__('Built-in wording is used until you publish your own.')],
            'details' => $details,
            'action_url' => url('/'),
        ];
    }

    protected function emailTemplate(string $language): ?EmailTemplate
    {
        return $this->draftEmail;
    }

    protected function appTemplate(string $channel, string $language): ?AppNotificationTemplate
    {
        return $this->draftApp;
    }
}
