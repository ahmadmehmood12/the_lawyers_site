<?php

namespace App\Notifications;

use App\Models\Hearing;
use App\Services\Pdf\NotificationPdfs;
use Illuminate\Notifications\AnonymousNotifiable;
use Illuminate\Support\Carbon;

/**
 * A hearing was scheduled, rescheduled, cancelled or its outcome recorded (NotifyHearingParticipants).
 * The email and WhatsApp message carry the updated case file PDF (client copy for clients).
 */
class HearingUpdated extends PlatformNotification
{
    public function __construct(public Hearing $hearing, public string $change, public bool $forClient = false, public ?int $clientId = null) {}

    public function event(): string
    {
        return 'hearing_update';
    }

    public function content(object $notifiable): array
    {
        $h = $this->hearing->loadMissing(['legalCase:id,title']);
        $title = match ($this->change) {
            'rescheduled' => __('Hearing rescheduled to :date', ['date' => $h->hearing_date->translatedFormat('d M Y')]),
            'cancelled' => __('Hearing on :date cancelled', ['date' => $h->hearing_date->translatedFormat('d M Y')]),
            'outcome' => __('Hearing update recorded'),
            default => __('New hearing on :date', ['date' => $h->hearing_date->translatedFormat('d M Y')]),
        };

        return [
            'title' => $title,
            'body' => $h->legalCase->title.($this->forClient && $h->client_note ? ' — '.$h->client_note : ''),
            'url' => $this->forClient ? route('portal.cases.show', $h->legal_case_id) : route('cases.show', ['case' => $h->legal_case_id, 'tab' => 'hearings']),
            'icon' => 'calendar',
        ];
    }

    public function mailData(object $notifiable): array
    {
        $h = $this->hearing->loadMissing(['legalCase:id,title,reference,case_number,stage', 'court:id,name', 'judge:id,name', 'assignedLawyer:id,name,phone']);
        $content = $this->content($notifiable);

        return [
            'subject' => $content['title'],
            'heading' => $content['title'],
            'greeting' => __('Dear :name,', ['name' => $this->recipientName($notifiable)]),
            'intro' => [
                match ($this->change) {
                    'rescheduled' => __('The hearing in the case below has been moved to a new date.'),
                    'cancelled' => __('The hearing in the case below has been cancelled. Your lawyer will share the next date.'),
                    'outcome' => __('The result of the hearing in the case below has been recorded.'),
                    default => __('A hearing has been fixed in the case below.'),
                },
                __('The updated case file is attached as a PDF.'),
            ],
            'details' => [
                __('Case') => $h->legalCase->title,
                __('Case number') => $h->legalCase->case_number ?: $h->legalCase->reference,
                __('Court') => $h->court?->name,
                __('Judge') => $h->judge?->name ?? $h->judge_name,
                __('Date and time') => $h->hearing_date->translatedFormat('l, d F Y').($h->hearing_time ? ', '.Carbon::parse($h->hearing_time)->format('h:i A') : ''),
                __('Purpose') => $h->purpose ?: $h->hearing_type?->label(),
                __('Reason') => match ($this->change) {
                    'cancelled' => $h->cancellation_reason,
                    default => null,
                },
                __('Order') => $this->change === 'outcome' ? $h->order_passed : null,
                __('Next date') => $this->change === 'outcome' ? $h->next_hearing_date?->translatedFormat('d F Y') : null,
                __('Note from your lawyer') => $this->forClient ? $h->client_note : null,
                __('Lawyer') => $h->assignedLawyer?->name,
            ],
            'action_label' => $this->forClient ? __('View my case') : __('Open the case file'),
            'action_url' => $notifiable instanceof AnonymousNotifiable ? null : $content['url'],
            'notice' => $this->forClient && in_array($this->change, ['scheduled', 'rescheduled'], true)
                ? __('Please be on time: reach the court at least 30 minutes early with your CNIC.')
                : null,
        ];
    }

    public function attachment(object $notifiable): ?array
    {
        return app(NotificationPdfs::class)->caseFile($this->hearing->legalCase()->firstOrFail(), $this->forClient);
    }

    public function whatsAppTemplate(object $notifiable): ?array
    {
        if (! in_array($this->change, ['rescheduled', 'cancelled', 'scheduled'], true)) {
            return null;
        }

        $h = $this->hearing->loadMissing(['legalCase:id,title']);

        return [
            'key' => 'hearing_'.$this->change,
            'variables' => [$notifiable->name ?? $this->recipientName($notifiable), $h->legalCase->title, $h->hearing_date->format('d M Y')],
            'subject' => $h,
            'organization_id' => $h->organization_id,
            'client_id' => $this->clientId,
            'dedupe' => 'wa:hearing-update:'.$h->id.':'.$this->change.':'.($this->clientId ? 'client:'.$this->clientId : 'user:'.($notifiable->id ?? 'x')),
        ];
    }

    public function templateModels(object $notifiable): array
    {
        return $this->hearingModels($this->hearing, $this->clientId);
    }

    /** In-app and push templates per change: hearing_scheduled, hearing_rescheduled, hearing_cancelled. */
    public function appTemplateKey(): string
    {
        return 'hearing_'.$this->change;
    }
}
