<?php

namespace App\Notifications;

/**
 * Admin "Send test" (Admin, Settings, WhatsApp and Admin, Notifications): the same base class, layout and
 * channels as a real notification, sent at once (notifyNow) through the channels the admin picked.
 * See docs/Features/Notifications-Guide.md#testing.
 */
class TestNotification extends PlatformNotification
{
    /**
     * @param  list<string|class-string>  $channels  Laravel channel names / classes to use, ignoring preferences
     */
    public function __construct(private array $channels) {}

    public function event(): string
    {
        return 'test';
    }

    /**
     * @return list<string|class-string>
     */
    public function via(object $notifiable): array
    {
        return $this->channels;
    }

    public function content(object $notifiable): array
    {
        return [
            'title' => __('Test notification from :site', ['site' => self::siteName()]),
            'body' => __('If you can see this, this channel works. Sent from the admin panel on :time.', ['time' => now()->format('d M Y, h:i A')]),
            'url' => route('admin.notifications.index'),
            'icon' => 'bell',
        ];
    }
}
