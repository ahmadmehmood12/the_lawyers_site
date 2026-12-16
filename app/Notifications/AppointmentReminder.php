<?php

namespace App\Notifications;

use App\Models\Appointment;
use App\Services\Pdf\NotificationPdfs;
use Illuminate\Notifications\AnonymousNotifiable;

/**
 * Appointment reminder (reminders:dispatch): clients at 7 PM the day before and 7 AM on the day, the lawyer in
 * the morning run. Says where to go (Google Meet link or chamber address) and carries the appointment slip PDF.
 */
class AppointmentReminder extends PlatformNotification
{
    public function __construct(public Appointment $appointment, public int $daysBefore, public bool $forClient) {}

    public function event(): string
    {
        return 'appointment';
    }

    public function content(object $notifiable): array
    {
        $a = $this->appointment->loadMissing(['lawyer:id,name', 'client:id,name']);
        $with = $this->forClient ? __('Consultation with :lawyer.', ['lawyer' => $a->lawyer->name]) : __('Consultation with :name.', ['name' => $a->client?->name ?? $a->contact_name]);

        return [
            'title' => __('Appointment reminder: :date', ['date' => $a->starts_at->translatedFormat('D d M, h:i A')]),
            'body' => $with.' '.$a->whereLabel(),
            'url' => $this->forClient ? route('portal.appointments.index') : route('appointments.index'),
            'icon' => 'clock',
        ];
    }

    public function mailTemplateKey(): string
    {
        return 'appointment_reminder';
    }

    public function mailData(object $notifiable): array
    {
        $a = $this->appointment->loadMissing(['lawyer:id,name', 'client:id,name']);
        $content = $this->content($notifiable);

        return [
            'subject' => $content['title'],
            'heading' => $content['title'],
            'greeting' => __('Dear :name,', ['name' => $this->recipientName($notifiable)]),
            'intro' => [__('This is a reminder of your upcoming consultation.'), __('The appointment details are attached as a PDF.')],
            'details' => [
                __('Lawyer') => $a->lawyer->name,
                __('Client') => $a->client?->name ?? $a->contact_name,
                __('Date and time') => $a->starts_at->translatedFormat('l, d F Y, h:i A'),
                __('Consultation type') => $a->mode->label(),
                __('Meeting link') => $a->isOnline() ? $a->meeting_link : null,
                __('Chamber address') => $a->isOnline() ? null : $a->chamberAddress(),
            ],
            'action_label' => __('View appointments'),
            'action_url' => $notifiable instanceof AnonymousNotifiable ? null : $content['url'],
            'notice' => $this->forClient ? __('Please confirm and be on time. If you cannot attend, cancel or ask for a new time.') : null,
        ];
    }

    public function mailReplacements(object $notifiable): array
    {
        $a = $this->appointment->loadMissing(['lawyer:id,name', 'client:id,name']);

        return ['lawyer' => $a->lawyer->name, 'client' => $a->client?->name ?? $a->contact_name, 'date' => $a->starts_at->translatedFormat('d F Y, h:i A'), 'where' => $a->whereLabel()];
    }

    public function attachment(object $notifiable): ?array
    {
        return app(NotificationPdfs::class)->appointment($this->appointment, $this->forClient);
    }

    public function whatsAppTemplate(object $notifiable): ?array
    {
        $a = $this->appointment->loadMissing('lawyer:id,name');

        return [
            'key' => 'appointment_reminder',
            'variables' => [
                $notifiable->name ?? $this->recipientName($notifiable),
                $a->lawyer->name,
                // {{3}}: the time followed by where to go, so templates approved with 3 values keep working.
                $a->starts_at->format('d M Y, h:i A').' · '.$a->whereLabel(),
            ],
            'subject' => $a,
            'organization_id' => $a->organization_id,
            'client_id' => $notifiable instanceof AnonymousNotifiable ? $a->client_id : null,
            'dedupe' => 'wa:appointment:'.$a->id.':'.$this->daysBefore.':'.($notifiable->id ?? ($notifiable instanceof AnonymousNotifiable ? 'client' : 'x')),
        ];
    }

    public function templateModels(object $notifiable): array
    {
        return $this->appointmentModels($this->appointment);
    }

    public function templateExtras(object $notifiable): array
    {
        $a = $this->appointment;

        return ['appointment.with' => $this->forClient ? $a->lawyer?->name : ($a->client?->name ?? $a->contact_name)];
    }
}
