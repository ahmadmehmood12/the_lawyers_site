<?php

namespace App\Models;

use App\Enums\AppointmentMode;
use App\Enums\AppointmentStatus;
use App\Models\Concerns\BelongsToOrganization;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;

#[Fillable(['organization_id', 'lawyer_id', 'client_id', 'requested_by', 'legal_case_id', 'contact_name', 'contact_phone', 'contact_email', 'mode', 'kind', 'starts_at', 'ends_at', 'status', 'fee', 'client_message', 'lawyer_notes', 'meeting_link', 'google_event_id', 'google_calendar_user_id', 'cancellation_reason', 'rescheduled_from_id'])]
class Appointment extends Model
{
    use BelongsToOrganization;

    /** @var array<string, mixed> Mirrors DB defaults so new instances are complete. */
    protected $attributes = ['status' => 'requested', 'mode' => 'in_person', 'kind' => 'consultation'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'starts_at' => 'datetime',
            'ends_at' => 'datetime',
            'status' => AppointmentStatus::class,
            'mode' => AppointmentMode::class,
            'fee' => 'decimal:2',
        ];
    }

    public function lawyer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'lawyer_id');
    }

    public function client(): BelongsTo
    {
        return $this->belongsTo(Client::class);
    }

    public function requester(): BelongsTo
    {
        return $this->belongsTo(User::class, 'requested_by');
    }

    /** The appointment this one replaced (the old row is cancelled, never edited). */
    public function rescheduledFrom(): BelongsTo
    {
        return $this->belongsTo(self::class, 'rescheduled_from_id');
    }

    /** The replacement booked when this appointment was rescheduled. */
    public function rescheduledTo(): HasOne
    {
        return $this->hasOne(self::class, 'rescheduled_from_id');
    }

    public function legalCase(): BelongsTo
    {
        return $this->belongsTo(LegalCase::class);
    }

    /** Whose Google Calendar holds the event (null with an event id = the platform account). */
    public function googleCalendarUser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'google_calendar_user_id');
    }

    public function isOnline(): bool
    {
        return $this->mode === AppointmentMode::Online;
    }

    /** Where an in-person appointment takes place: the lawyer's chamber address, else the firm's address. */
    public function chamberAddress(): ?string
    {
        $this->loadMissing(['lawyer.lawyerProfile:id,user_id,chamber_address', 'organization:id,address']);
        $address = $this->lawyer?->lawyerProfile?->chamber_address ?: $this->organization?->address;

        return filled($address) ? trim(preg_replace('/\s+/u', ' ', (string) $address) ?? '') : null;
    }

    /**
     * One line saying where to go: the meeting link for an online appointment, the chamber address
     * for an in-person one. Single line (no tabs or line breaks), so it fits a WhatsApp template value.
     */
    public function whereLabel(): string
    {
        if ($this->isOnline()) {
            return filled($this->meeting_link)
                ? __('Online, join: :link', ['link' => $this->meeting_link])
                : __('Online (the meeting link will be shared before the appointment)');
        }

        $address = $this->chamberAddress();

        return $address ? __('In person at :address', ['address' => $address]) : __('In person');
    }
}
