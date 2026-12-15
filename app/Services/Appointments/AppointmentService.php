<?php

namespace App\Services\Appointments;

use App\Enums\AppointmentMode;
use App\Enums\AppointmentStatus;
use App\Models\Appointment;
use App\Models\AvailabilitySlot;
use App\Models\Client;
use App\Models\LawyerProfile;
use App\Models\Organization;
use App\Models\User;
use App\Notifications\AppointmentUpdated;
use App\Services\Access\OrganizationAccess;
use App\Services\Google\GoogleCalendar;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification as NotificationFacade;
use Illuminate\Validation\ValidationException;

/**
 * Consultations and appointments (docs/Modules/Appointments.md).
 * Slots come from the lawyer's weekly availability minus holidays and
 * already-booked (requested/confirmed) appointments.
 */
class AppointmentService
{
    public const SLOT_MINUTES = 30;

    /**
     * @return Collection<int, array{starts_at: string, mode: string}>
     */
    public function availableSlots(User $lawyer, Carbon $from, int $days = 14): Collection
    {
        $slots = $lawyer->availabilitySlots()->get()->groupBy('weekday');
        $holidays = $lawyer->unavailableDates()->whereBetween('date', [$from->toDateString(), $from->copy()->addDays($days)->toDateString()])->pluck('date')->map->toDateString()->all();
        $booked = Appointment::query()->where('lawyer_id', $lawyer->id)
            ->whereIn('status', [AppointmentStatus::Requested->value, AppointmentStatus::Confirmed->value])
            ->whereBetween('starts_at', [$from, $from->copy()->addDays($days + 1)])
            ->get(['starts_at', 'ends_at']);

        $result = collect();
        for ($d = 0; $d <= $days; $d++) {
            $day = $from->copy()->addDays($d)->startOfDay();
            if (in_array($day->toDateString(), $holidays, true)) {
                continue;
            }
            foreach ($slots->get($day->dayOfWeek, []) as $window) {
                $cursor = $day->copy()->setTimeFromTimeString($window->starts_at);
                $end = $day->copy()->setTimeFromTimeString($window->ends_at);
                while ($cursor->copy()->addMinutes(self::SLOT_MINUTES)->lte($end)) {
                    $slotEnd = $cursor->copy()->addMinutes(self::SLOT_MINUTES);
                    $clash = $booked->contains(fn ($a) => $a->starts_at->lt($slotEnd) && $a->ends_at->gt($cursor));
                    if (! $clash && $cursor->isFuture()) {
                        $result->push(['starts_at' => $cursor->toIso8601String(), 'mode' => $window->mode]);
                    }
                    $cursor = $slotEnd;
                }
            }
        }

        return $result;
    }

    /** A client books a consultation from the public profile. */
    public function request(User $clientUser, LawyerProfile $profile, Carbon $startsAt, AppointmentMode $mode, ?string $message): Appointment
    {
        if (! $profile->accepting_clients) {
            throw ValidationException::withMessages(['starts_at' => __('This lawyer is not accepting new clients.')]);
        }

        $lawyer = $profile->user;
        if (! $this->availableSlots($lawyer, $startsAt->copy()->startOfDay(), 0)->contains(fn ($s) => Carbon::parse($s['starts_at'])->equalTo($startsAt))) {
            throw ValidationException::withMessages(['starts_at' => __('This time is no longer available. Please choose another slot.')]);
        }

        $organization = $lawyer->organizations()->orderByRaw("organizations.type = 'solo' DESC")->firstOrFail();

        return DB::transaction(function () use ($clientUser, $lawyer, $organization, $startsAt, $mode, $message, $profile): Appointment {
            $client = Client::query()->firstOrCreate(
                ['organization_id' => $organization->id, 'user_id' => $clientUser->id],
                ['type' => 'individual', 'name' => $clientUser->name, 'email' => $clientUser->email, 'phone' => $clientUser->phone, 'preferred_locale' => $clientUser->locale],
            );

            $appointment = $organization->appointments()->create([
                'lawyer_id' => $lawyer->id, 'client_id' => $client->id, 'requested_by' => $clientUser->id,
                'contact_name' => $clientUser->name, 'contact_phone' => $clientUser->phone, 'contact_email' => $clientUser->email,
                'mode' => $mode, 'kind' => 'consultation', 'starts_at' => $startsAt, 'ends_at' => $startsAt->copy()->addMinutes(self::SLOT_MINUTES),
                'status' => AppointmentStatus::Requested, 'client_message' => $message, 'fee' => $profile->consultation_fee_min,
            ]);

            // Booked: the lawyer gets the request, the client gets a receipt.
            DB::afterCommit(fn () => $this->notifyParties($appointment, 'requested', lawyer: true, client: false));
            DB::afterCommit(fn () => $this->notifyParties($appointment, 'booked', lawyer: false, client: true));

            return $appointment;
        });
    }

    /** @param  array<string, mixed>  $data */
    public function createByLawyer(Organization $organization, User $lawyer, array $data): Appointment
    {
        $client = isset($data['client_id']) ? Client::query()->forOrganization($organization)->findOrFail($data['client_id']) : null;
        $start = Carbon::parse($data['starts_at']);

        $appointment = $organization->appointments()->create([
            'lawyer_id' => $lawyer->id, 'client_id' => $client?->id, 'legal_case_id' => $data['legal_case_id'] ?? null,
            'contact_name' => $client?->name ?? $data['contact_name'], 'contact_phone' => $client?->phone ?? ($data['contact_phone'] ?? null),
            'mode' => $data['mode'], 'kind' => $data['kind'] ?? 'meeting', 'starts_at' => $start, 'ends_at' => $start->copy()->addMinutes((int) ($data['duration'] ?? 30)),
            'status' => AppointmentStatus::Confirmed, 'fee' => $data['fee'] ?? null, 'lawyer_notes' => $data['lawyer_notes'] ?? null, 'meeting_link' => $data['meeting_link'] ?? null,
        ]);
        $this->syncCalendar($appointment);
        $this->notifyParties($appointment, 'confirmed', lawyer: false, client: true);

        return $appointment;
    }

    /**
     * The lawyer an appointment is created for: the actor, or (for members allowed to manage
     * appointments) another lawyer of the same organization.
     */
    public function resolveLawyer(User $actor, Organization $organization, ?int $lawyerId): User
    {
        if (! $lawyerId || $lawyerId === $actor->id) {
            return $actor;
        }

        $access = app(OrganizationAccess::class);
        abort_unless($access->allows($actor, $organization, 'appointments.manage'), 403);
        $lawyer = User::findOrFail($lawyerId);
        abort_unless($access->isMember($lawyer, $organization), 404);

        return $lawyer;
    }

    /**
     * Replaces a lawyer's weekly working hours.
     *
     * @param  list<array{weekday: int, starts_at: string, ends_at: string, mode: string}>  $slots
     */
    public function saveAvailability(User $lawyer, array $slots): void
    {
        DB::transaction(function () use ($lawyer, $slots): void {
            AvailabilitySlot::query()->where('user_id', $lawyer->id)->delete();
            foreach ($slots as $slot) {
                AvailabilitySlot::create([...$slot, 'user_id' => $lawyer->id]);
            }
        });
    }

    public function transition(Appointment $appointment, AppointmentStatus $to, ?string $reason, User $actor, ?string $meetingLink = null): Appointment
    {
        if (filled($meetingLink)) {
            $appointment->update(['meeting_link' => $meetingLink]);
        }

        $allowed = match ($appointment->status) {
            AppointmentStatus::Requested => [AppointmentStatus::Confirmed, AppointmentStatus::Declined, AppointmentStatus::Cancelled],
            AppointmentStatus::Confirmed => [AppointmentStatus::Completed, AppointmentStatus::Cancelled, AppointmentStatus::NoShow],
            default => [],
        };

        if (! in_array($to, $allowed, true)) {
            throw ValidationException::withMessages(['status' => __('This status change is not allowed.')]);
        }

        $appointment->update(['status' => $to, 'cancellation_reason' => in_array($to, [AppointmentStatus::Cancelled, AppointmentStatus::Declined], true) ? $reason : $appointment->cancellation_reason]);

        // Confirmed: on Google Calendar (with a Meet link when online), before the message so it carries the link.
        // Cancelled / declined: the event is removed.
        $this->syncCalendar($appointment);

        // Accepted / declined: the client. Cancelled: both parties. Completed / missed: the other side.
        match ($to) {
            AppointmentStatus::Confirmed, AppointmentStatus::Declined => $this->notifyParties($appointment, $to->value, lawyer: false, client: true),
            AppointmentStatus::Cancelled => $this->notifyParties($appointment, 'cancelled', lawyer: true, client: true),
            default => $this->notifyParties($appointment, $to->value, lawyer: $actor->id !== $appointment->lawyer_id, client: $actor->id === $appointment->lawyer_id),
        };

        return $appointment;
    }

    /**
     * Moves an appointment: the old row is cancelled and kept, a new row is linked through
     * rescheduled_from_id. A lawyer's reschedule is confirmed straight away; a client's is a
     * request (status requested) that the lawyer accepts or declines. Both parties are told.
     */
    public function reschedule(Appointment $appointment, Carbon $startsAt, User $actor, ?string $reason = null): Appointment
    {
        if (! in_array($appointment->status, [AppointmentStatus::Requested, AppointmentStatus::Confirmed], true)) {
            throw ValidationException::withMessages(['starts_at' => __('Only open appointments can be rescheduled.')]);
        }

        $byLawyer = $actor->id === $appointment->lawyer_id || ! $actor->isClient();
        if (! $byLawyer && ! $this->availableSlots($appointment->lawyer, $startsAt->copy()->startOfDay(), 0)->contains(fn ($s) => Carbon::parse($s['starts_at'])->equalTo($startsAt))) {
            throw ValidationException::withMessages(['starts_at' => __('This time is no longer available. Please choose another slot.')]);
        }

        return DB::transaction(function () use ($appointment, $startsAt, $actor, $byLawyer, $reason): Appointment {
            $duration = $appointment->starts_at->diffInMinutes($appointment->ends_at);
            // The Google event belongs to the old row (it is removed with it); the new row gets its own, and a fresh
            // Meet link when the old link was the one Google made for that event.
            $new = $appointment->replicate(['status', 'rescheduled_from_id', 'google_event_id', 'google_calendar_user_id']);
            $new->fill([
                'starts_at' => $startsAt, 'ends_at' => $startsAt->copy()->addMinutes($duration),
                'status' => $byLawyer ? AppointmentStatus::Confirmed : AppointmentStatus::Requested,
                'rescheduled_from_id' => $appointment->id,
                'meeting_link' => $appointment->google_event_id && str_contains((string) $appointment->meeting_link, 'meet.google.com') ? null : $appointment->meeting_link,
            ])->save();
            $appointment->update(['status' => AppointmentStatus::Cancelled, 'cancellation_reason' => $reason ?: __('Rescheduled')]);
            activity('appointments')->causedBy($actor)->performedOn($new)->withProperties(['from' => $appointment->starts_at->toIso8601String(), 'to' => $startsAt->toIso8601String(), 'reason' => $reason])->log('appointment_rescheduled');

            DB::afterCommit(function () use ($appointment, $new, $byLawyer): void {
                $this->syncCalendar($appointment, $new);
                $this->notifyParties($new, $byLawyer ? 'rescheduled' : 'reschedule_requested', lawyer: true, client: true);
            });

            return $new;
        });
    }

    /** Google Calendar + Meet (docs/Features/Google-Calendar.md); does nothing when it is off, never throws. */
    private function syncCalendar(Appointment ...$appointments): void
    {
        foreach ($appointments as $appointment) {
            app(GoogleCalendar::class)->syncAppointment($appointment);
        }
    }

    /**
     * Sends one appointment message to the lawyer and/or the client. Clients with a portal
     * account get it like any user (preferences apply). Otherwise the client record's email is
     * used, and WhatsApp only with recorded consent, exactly like hearing reminders.
     */
    public function notifyParties(Appointment $appointment, string $change, bool $lawyer, bool $client): void
    {
        $appointment->loadMissing(['lawyer', 'client.user']);

        if ($lawyer && ! $appointment->lawyer->isSuspended()) {
            $appointment->lawyer->notify(new AppointmentUpdated($appointment, $change, false));
        }

        if (! $client) {
            return;
        }

        $record = $appointment->client;
        if ($record?->user && ! $record->user->isSuspended()) {
            $record->user->notify(new AppointmentUpdated($appointment, $change, true));

            return;
        }

        $email = $record?->email ?? $appointment->contact_email;
        $route = $email ? NotificationFacade::route('mail', [$email => $record?->name ?? $appointment->contact_name]) : null;
        if ($record?->hasWhatsAppConsent() && $record->whatsAppNumber()) {
            $route = ($route ?? NotificationFacade::route('whatsapp', $record->whatsAppNumber()))->route('whatsapp', $record->whatsAppNumber());
        }
        $route?->notify((new AppointmentUpdated($appointment, $change, true))->locale($record?->preferred_locale ?: 'en'));
    }
}
