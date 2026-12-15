<?php

namespace App\Console\Commands;

use App\Enums\AppointmentStatus;
use App\Enums\DeliveryStatus;
use App\Enums\HearingStatus;
use App\Enums\NotificationChannel;
use App\Models\Appointment;
use App\Models\Hearing;
use App\Models\NotificationDelivery;
use App\Models\User;
use App\Notifications\DailyCauseList;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Carbon;

/**
 * 7 AM: every lawyer with a hearing or a confirmed appointment today gets today's cause list (DailyCauseList,
 * diary page PDF by email and WhatsApp). The lawyer of a hearing is the same one HearingRecipients notifies:
 * the assigned lawyer, else the case's lead lawyer. Claimed once per lawyer and day, so re-runs never repeat it.
 */
#[Signature('reminders:cause-list {--date= : Pretend today is this date (YYYY-MM-DD)}')]
#[Description('Send each lawyer today\'s cause list with the diary page PDF')]
class SendCauseLists extends Command
{
    public function handle(): int
    {
        $date = $this->option('date') ? Carbon::parse($this->option('date'))->startOfDay() : today();

        /** @var array<int, array{hearings: list<int>, appointments: list<int>, organization: ?string, organization_id: ?int}> $byLawyer */
        $byLawyer = [];

        Hearing::query()->where('status', HearingStatus::Scheduled->value)->whereDate('hearing_date', $date)
            ->with(['legalCase:id,organization_id', 'legalCase.lawyers:users.id', 'organization:id,name'])
            ->chunkById(200, function ($hearings) use (&$byLawyer): void {
                foreach ($hearings as $hearing) {
                    $lawyerId = $hearing->assigned_lawyer_id ?? $hearing->legalCase?->lawyers->firstWhere('pivot.role', 'lead')?->id;
                    if (! $lawyerId) {
                        continue;
                    }
                    $byLawyer[$lawyerId] ??= ['hearings' => [], 'appointments' => [], 'organization' => $hearing->organization?->name, 'organization_id' => $hearing->organization_id];
                    $byLawyer[$lawyerId]['hearings'][] = $hearing->id;
                }
            });

        Appointment::query()->where('status', AppointmentStatus::Confirmed->value)
            ->whereBetween('starts_at', [$date->copy()->startOfDay(), $date->copy()->endOfDay()])
            ->with('organization:id,name')
            ->chunkById(200, function ($appointments) use (&$byLawyer): void {
                foreach ($appointments as $appointment) {
                    $byLawyer[$appointment->lawyer_id] ??= ['hearings' => [], 'appointments' => [], 'organization' => $appointment->organization?->name, 'organization_id' => $appointment->organization_id];
                    $byLawyer[$appointment->lawyer_id]['appointments'][] = $appointment->id;
                }
            });

        $sent = 0;
        foreach (User::query()->whereIn('id', array_keys($byLawyer))->get() as $lawyer) {
            $day = $byLawyer[$lawyer->id];
            if ($lawyer->isSuspended() || ! $this->claim($lawyer, $date->toDateString(), $day['organization_id'])) {
                continue;
            }

            $lawyer->notify(new DailyCauseList($date->toDateString(), $day['hearings'], $day['appointments'], $day['organization']));
            $sent++;
        }

        $this->info("Cause lists sent: {$sent}");

        return self::SUCCESS;
    }

    /** One cause list per lawyer and day (the row also shows the run in the reminder statistics). */
    private function claim(User $lawyer, string $date, ?int $organizationId): bool
    {
        return NotificationDelivery::query()->insertOrIgnore([
            'channel' => NotificationChannel::InApp->value,
            'event' => 'cause_list',
            'subject_type' => $lawyer->getMorphClass(),
            'subject_id' => $lawyer->id,
            'organization_id' => $organizationId,
            'user_id' => $lawyer->id,
            'recipient' => 'batch',
            'status' => DeliveryStatus::Sent->value,
            'dedupe_key' => "reminder:cause-list:{$lawyer->id}:{$date}",
            'sent_at' => now(),
            'created_at' => now(),
            'updated_at' => now(),
        ]) === 1;
    }
}
