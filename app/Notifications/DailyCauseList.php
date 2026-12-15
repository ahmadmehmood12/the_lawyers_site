<?php

namespace App\Notifications;

use App\Models\Appointment;
use App\Models\Hearing;
use App\Services\Pdf\NotificationPdfs;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * The lawyer's cause list for the day, sent at 7 AM by reminders:cause-list (docs/Features/Notifications-Guide.md).
 * In-app/push carry a one-line summary; email and WhatsApp carry the diary page PDF (hearings by court with time,
 * case, judge, stage and the last order, plus the day's appointments). Uses the hearing reminder preferences.
 */
class DailyCauseList extends PlatformNotification
{
    /**
     * @param  list<int>  $hearingIds
     * @param  list<int>  $appointmentIds
     */
    public function __construct(public string $date, public array $hearingIds, public array $appointmentIds, public ?string $organizationName = null) {}

    public function event(): string
    {
        return 'hearing_reminder';
    }

    public function mailTemplateKey(): string
    {
        return 'daily_cause_list';
    }

    private function day(): Carbon
    {
        return Carbon::parse($this->date);
    }

    /** @return Collection<int, Hearing> */
    private function hearings(): Collection
    {
        return Hearing::query()->whereIn('id', $this->hearingIds)
            ->with(['legalCase:id,title,reference,case_number,stage,fir_number,police_station', 'legalCase.clients:id,name,phone', 'court:id,name', 'judge:id,name', 'previousHearing:id,hearing_date,order_passed,adjournment_reason'])
            ->orderByRaw('hearing_time IS NULL, hearing_time')->get();
    }

    /** @return Collection<int, Appointment> */
    private function appointments(): Collection
    {
        return Appointment::query()->whereIn('id', $this->appointmentIds)->with(['client:id,name,phone', 'lawyer.lawyerProfile:id,user_id,chamber_address', 'organization:id,address'])->orderBy('starts_at')->get();
    }

    /** "5 hearings in 3 courts, 1 appointment", for the message and WhatsApp {{3}}. */
    private function summary(?Collection $hearings = null): string
    {
        $hearings ??= $this->hearings();
        $parts = [trans_choice(':count hearing|:count hearings', $hearings->count(), ['count' => $hearings->count()])];
        $courts = $hearings->pluck('court_id')->unique()->count();
        if ($hearings->isNotEmpty()) {
            $parts[0] .= ' '.trans_choice('in :count court|in :count courts', $courts, ['count' => $courts]);
        }
        if ($this->appointmentIds !== []) {
            $parts[] = trans_choice(':count appointment|:count appointments', count($this->appointmentIds), ['count' => count($this->appointmentIds)]);
        }

        return implode(', ', $parts);
    }

    public function content(object $notifiable): array
    {
        $hearings = $this->hearings();
        $first = $hearings->first(fn ($h) => $h->hearing_time);

        return [
            'title' => __('Today’s cause list: :summary', ['summary' => $this->summary($hearings)]),
            'body' => $hearings->isEmpty()
                ? __('No hearings today. Open the diary for your appointments.')
                : __('Courts: :courts.', ['courts' => $hearings->map(fn ($h) => $h->court?->name)->filter()->unique()->join(', ')])
                    .($first ? ' '.__('First at :time.', ['time' => Carbon::parse($first->hearing_time)->format('h:i A')]) : ''),
            'url' => route('diary.index', ['view' => 'day', 'date' => $this->date]),
            'icon' => 'calendar',
        ];
    }

    public function mailData(object $notifiable): array
    {
        $hearings = $this->hearings();
        $content = $this->content($notifiable);
        $details = [];
        foreach ($hearings->take(15) as $h) {
            $key = ($h->hearing_time ? Carbon::parse($h->hearing_time)->format('h:i A') : __('Any time')).' · '.($h->court?->name ?? __('Court'));
            $details[$key.str_repeat("\u{200B}", count($details))] = $h->legalCase->title.($h->legalCase->stage ? ' ('.$h->legalCase->stage.')' : '');
        }

        return [
            'subject' => __('Your cause list for :date', ['date' => $this->day()->translatedFormat('l, d F Y')]),
            'heading' => __('Cause list for :date', ['date' => $this->day()->translatedFormat('l, d F Y')]),
            'greeting' => __('Good morning :name,', ['name' => $this->recipientName($notifiable)]),
            'intro' => [__('Your court diary for today: :summary.', ['summary' => $this->summary($hearings)]), __('The diary page with courts, times, judges, stages and the last orders is attached as a PDF.')],
            'details' => $details,
            'action_label' => __('Open today’s diary'),
            'action_url' => $content['url'],
            'notice' => $hearings->count() > 15 ? __('Only the first 15 hearings are listed here; the PDF has all of them.') : null,
        ];
    }

    public function mailReplacements(object $notifiable): array
    {
        return ['date' => $this->day()->translatedFormat('l, d F Y'), 'count' => $this->summary()];
    }

    public function attachment(object $notifiable): ?array
    {
        return app(NotificationPdfs::class)->causeList($notifiable, $this->day(), $this->hearings(), $this->appointments(), $this->organizationName);
    }

    public function whatsAppTemplate(object $notifiable): ?array
    {
        return [
            'key' => 'daily_cause_list',
            'variables' => [$notifiable->name ?? '', $this->day()->format('D d M Y'), $this->summary()],
            'subject' => null,
            'organization_id' => null,
            'dedupe' => 'wa:cause-list:'.($notifiable->id ?? 'x').':'.$this->date,
        ];
    }
}
