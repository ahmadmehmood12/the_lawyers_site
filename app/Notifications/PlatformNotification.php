<?php

namespace App\Notifications;

use App\Enums\NotificationChannel;
use App\Models\AppNotificationTemplate;
use App\Models\Appointment;
use App\Models\EmailTemplate;
use App\Models\Hearing;
use App\Models\Setting;
use App\Models\User;
use App\Notifications\Channels\PushChannel;
use App\Notifications\Channels\WhatsAppChannel;
use App\Services\Mobile\MobileAppConfig;
use App\Support\Notifications\EmailLayout;
use App\Support\Notifications\NotificationPlaceholders;
use App\Support\Notifications\TemplateText;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\AnonymousNotifiable;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * Base for all user notifications (docs/Modules/Notifications.md).
 *  - Always queued; never blocks a request.
 *  - Channels are filtered by the user's notification_preferences per event
 *    (in-app and email default ON; WhatsApp requires an explicit opt-in row).
 *  - Rendered in the recipient's locale (User implements preferredLocale()).
 */
abstract class PlatformNotification extends Notification implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    /** Preference event key, e.g. hearing_reminder. */
    abstract public function event(): string;

    /** @return array{title: string, body: string, url?: string|null, icon?: string} */
    abstract public function content(object $notifiable): array;

    /** WhatsApp template key + ordered variables, or null if not sent on WhatsApp. */
    public function whatsAppTemplate(object $notifiable): ?array
    {
        return null;
    }

    /**
     * A PDF that travels with the email and the WhatsApp message (case file, appointment slip, cause list),
     * or null. Built only when a channel actually sends, in the recipient's locale.
     *
     * @return array{filename: string, content: string, mime: string}|null
     */
    public function attachment(object $notifiable): ?array
    {
        return null;
    }

    /**
     * @return list<string|class-string>
     */
    public function via(object $notifiable): array
    {
        if ($notifiable instanceof AnonymousNotifiable) {
            // On-demand recipients (clients without a portal account): the caller only adds a
            // whatsapp route when consent is recorded, so each route present is a channel to use.
            return array_values(array_filter([
                $notifiable->routeNotificationFor('mail') ? 'mail' : null,
                $notifiable->routeNotificationFor('whatsapp') && $this->whatsAppTemplate($notifiable) ? WhatsAppChannel::class : null,
            ]));
        }

        if (! $notifiable instanceof User) {
            return ['mail'];
        }

        $preferences = $notifiable->notificationPreferences()->where('event', $this->event())->pluck('enabled', 'channel');
        $enabled = fn (NotificationChannel $c, bool $default) => (bool) ($preferences[$c->value] ?? $default);
        $channels = [];

        if ($enabled(NotificationChannel::InApp, true)) {
            $channels[] = 'database';
        }

        if ($enabled(NotificationChannel::Email, true) && $notifiable->email) {
            $channels[] = 'mail';
        }

        if ($notifiable->hasWhatsAppConsent() && $enabled(NotificationChannel::WhatsApp, false) && $notifiable->phone && $this->whatsAppTemplate($notifiable)) {
            $channels[] = WhatsAppChannel::class;
        }

        // Mobile push (FCM / Expo) to the user's registered device; on by default per event.
        if ($notifiable->fcm_token && $enabled(NotificationChannel::Push, true) && app(MobileAppConfig::class)->canPush($notifiable->fcm_token)) {
            $channels[] = PushChannel::class;
        }

        return $channels;
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(object $notifiable): array
    {
        return [...$this->appContent($notifiable, 'in_app'), 'event' => $this->event()];
    }

    /**
     * Title and body for the bell (in_app) or a phone banner (push): the admin's published template for this
     * event and language when there is one (Admin, Notifications), otherwise the built-in content().
     *
     * @return array{title: string, body: string, url?: string|null, icon?: string}
     */
    public function appContent(object $notifiable, string $channel): array
    {
        $content = $this->content($notifiable);
        $template = $this->appTemplate($channel, $this->locale ?? app()->getLocale());

        if (! $template) {
            return $content;
        }

        $values = $this->templateValues($notifiable);

        return [...$content, 'title' => TemplateText::render($template->title, $values), 'body' => TemplateText::render($template->body, $values)];
    }

    /** The admin's published in-app / push template (overridden by previews and tests to use a draft). */
    protected function appTemplate(string $channel, string $language): ?AppNotificationTemplate
    {
        return AppNotificationTemplate::usable($channel, $this->appTemplateKey(), $language);
    }

    /** The admin's published email template (overridden by previews and tests to use a draft). */
    protected function emailTemplate(string $language): ?EmailTemplate
    {
        return EmailTemplate::usable($this->mailTemplateKey(), $language);
    }

    /** Key of the in-app / push template (defaults to the email key). */
    public function appTemplateKey(): string
    {
        return $this->mailTemplateKey();
    }

    /**
     * Models behind the named placeholders ({{case.title}}, {{hearing.date}} …). Keys from
     * NotificationPlaceholders::ModelGroups: client, lawyer, law_firm, case, hearing, appointment, payment.
     *
     * @return array<string, mixed>
     */
    public function templateModels(object $notifiable): array
    {
        return [];
    }

    /**
     * Placeholder models for a hearing message: the hearing, its case, the assigned (or lead) lawyer, the client
     * the message is about (or the case's primary client) and the chambers.
     *
     * @return array<string, mixed>
     */
    protected function hearingModels(Hearing $hearing, ?int $clientId = null): array
    {
        $hearing->loadMissing(['legalCase.clients', 'legalCase.lawyers.lawyerProfile', 'legalCase.court', 'court', 'judge', 'assignedLawyer.lawyerProfile', 'organization']);
        $case = $hearing->legalCase;
        $clients = $case?->clients ?? collect();

        return array_filter([
            'hearing' => $hearing,
            'case' => $case,
            'lawyer' => $hearing->assignedLawyer ?? $case?->lawyers->firstWhere('pivot.role', 'lead') ?? $case?->lawyers->first(),
            'client' => ($clientId ? $clients->firstWhere('id', $clientId) : null) ?? $clients->firstWhere('pivot.is_primary', true) ?? $clients->first(),
            'law_firm' => $hearing->organization,
        ]);
    }

    /**
     * Placeholder models for an appointment message; a booking without a client record uses its contact details.
     *
     * @return array<string, mixed>
     */
    protected function appointmentModels(Appointment $appointment): array
    {
        $appointment->loadMissing(['lawyer.lawyerProfile', 'client', 'organization']);

        return array_filter([
            'appointment' => $appointment,
            'lawyer' => $appointment->lawyer,
            'client' => $appointment->client ?? ['name' => $appointment->contact_name, 'email' => $appointment->contact_email, 'phone' => $appointment->contact_phone],
            'law_firm' => $appointment->organization,
        ]);
    }

    /**
     * Placeholder values only this notification knows (fields marked 'extra', e.g. appointment.with).
     *
     * @return array<string, string|null>
     */
    public function templateExtras(object $notifiable): array
    {
        return [];
    }

    /**
     * Every named placeholder value for this message and recipient.
     *
     * @return array<string, string>
     */
    public function templateValues(object $notifiable): array
    {
        return NotificationPlaceholders::resolve($this->templateModels($notifiable), $notifiable, $this->mailReplacements($notifiable), $this->templateExtras($notifiable));
    }

    /**
     * Branded email (resources/views/mail/notification.blade.php). Subclasses override
     * mailData() to add a details table, notice and action; admins can override subject,
     * heading, intro and outro per event in Admin, Email templates (EmailTemplate).
     */
    public function toMail(object $notifiable): MailMessage
    {
        $data = [
            'greeting' => null, 'code' => null, 'intro' => [], 'details' => [], 'action_label' => __('Open'), 'action_url' => null, 'notice' => null, 'outro' => [],
            'preheader' => null, 'body_html' => null, 'layout' => EmailLayout::options(null),
            ...$this->mailData($notifiable),
        ];
        $language = $this->locale ?? app()->getLocale();

        if ($template = $this->emailTemplate($language)) {
            $data = [...$data, ...$this->applyEmailTemplate($template, $notifiable)];
        }

        $message = (new MailMessage)
            ->subject($data['subject'])
            ->view(['html' => 'mail.notification', 'text' => 'mail.notification-text'], [
                ...EmailLayout::shared(),
                ...$data,
                'site' => self::siteName(),
                'rtl' => $language === 'ur',
            ]);

        if ($file = $this->attachment($notifiable)) {
            $message->attachData($file['content'], $file['filename'], ['mime' => $file['mime']]);
        }

        return $message;
    }

    /**
     * The admin's email template over the built-in content: named placeholders ({{case.title}}) and, for rows
     * saved before the redesign, the old :name style. The details table, PDF and links stay as built in.
     *
     * @return array<string, mixed>
     */
    public function applyEmailTemplate(EmailTemplate $template, object $notifiable): array
    {
        $legacy = [':name' => $this->recipientName($notifiable), ':site' => self::siteName(), ...collect($this->mailReplacements($notifiable))->mapWithKeys(fn ($v, $k) => [':'.$k => (string) $v])->all()];
        $values = $this->templateValues($notifiable);
        $fill = fn (?string $text) => filled($text) ? TemplateText::render(strtr($text, $legacy), $values) : null;
        $lines = fn (?string $text) => filled($text) ? array_values(array_filter(explode("\n", (string) $fill($text)))) : null;
        $data = ['subject' => $fill($template->subject), 'layout' => EmailLayout::options($template->options)];

        foreach (['heading' => $fill($template->heading), 'preheader' => $fill($template->preheader), 'intro' => $lines($template->intro), 'outro' => $lines($template->outro)] as $field => $value) {
            if ($value !== null) {
                $data[$field] = $value;
            }
        }

        if (filled($template->body)) {
            $data['body_html'] = TemplateText::renderHtml(strtr($template->body, array_map('e', $legacy)), $values);
        }

        if (filled($data['layout']['footer_text'])) {
            $data['layout']['footer_text'] = $fill($data['layout']['footer_text']);
        }

        return $data;
    }

    /**
     * Email content. Default: built from content(); override for a richer email.
     *
     * @return array{subject: string, heading: string, greeting?: string|null, intro?: list<string>, details?: array<string, string|null>, action_label?: string, action_url?: string|null, notice?: string|null, outro?: list<string>}
     */
    public function mailData(object $notifiable): array
    {
        $content = $this->content($notifiable);

        return [
            'subject' => $content['title'],
            'heading' => $content['title'],
            'greeting' => __('Dear :name,', ['name' => $this->recipientName($notifiable)]),
            'intro' => [$content['body']],
            'action_url' => $notifiable instanceof AnonymousNotifiable ? null : ($content['url'] ?? null),
        ];
    }

    /** Key for an admin-editable EmailTemplate (defaults to the preference event). */
    public function mailTemplateKey(): string
    {
        return $this->event();
    }

    /**
     * Flat values for value placeholder groups (plan, invitation, support …) and the old :placeholders.
     *
     * @return array<string, string|int|null>
     */
    public function mailReplacements(object $notifiable): array
    {
        return [];
    }

    protected function recipientName(object $notifiable): string
    {
        if ($notifiable instanceof AnonymousNotifiable) {
            $mail = $notifiable->routeNotificationFor('mail');

            return is_array($mail) ? (string) (array_values($mail)[0] ?? __('Sir/Madam')) : __('Sir/Madam');
        }

        return (string) ($notifiable->name ?? __('Sir/Madam'));
    }

    public static function siteName(): string
    {
        return Setting::get('site_name') ?: (string) config('app.name');
    }
}
