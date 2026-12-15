<?php

namespace App\Services\Pdf;

use App\Enums\HearingStatus;
use App\Enums\TaskStatus;
use App\Models\Appointment;
use App\Models\Document;
use App\Models\Hearing;
use App\Models\LegalCase;
use App\Models\Setting;
use App\Models\User;
use App\Notifications\PlatformNotification;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * The PDFs attached to notification emails and WhatsApp messages (docs/Features/Notifications-Guide.md):
 *  - caseFile(): the case file sent with every hearing message (scheduled, rescheduled, cancelled, reminders).
 *    The client copy holds only what the client portal shows (client-visible hearings and timeline,
 *    documents shared with them, the client summary); internal notes and strategy are never included.
 *  - appointment(): the booking slip sent with every appointment / consultation message.
 *  - causeList(): the lawyer's daily diary page (07:00), hearings grouped by court plus the day's appointments.
 * Rendered with mPDF in the current locale (Urdu shapes correctly), see PdfRenderer.
 */
class NotificationPdfs
{
    public function __construct(private PdfRenderer $pdf) {}

    /**
     * @return array{filename: string, content: string, mime: string}
     */
    public function caseFile(LegalCase $case, bool $forClient): array
    {
        $case->loadMissing([
            'court:id,name', 'judge:id,name', 'district:id,name', 'organization:id,name,address,phone,email',
            'lawyers:id,name,phone,email', 'clients:id,name,phone,email', 'parties',
        ]);

        $hearings = $case->hearings()
            ->with(['court:id,name', 'judge:id,name', 'assignedLawyer:id,name'])
            ->when($forClient, fn ($q) => $q->where('visible_to_client', true)->where('status', '!=', HearingStatus::Rescheduled->value))
            ->orderBy('hearing_date')->orderByRaw('hearing_time IS NULL, hearing_time')
            ->get();

        $next = $hearings->first(fn ($h) => $h->status === HearingStatus::Scheduled && $h->hearing_date->gte(today()));

        // The latest 80 entries, shown oldest first so the file reads as a story.
        $timeline = $case->events()
            ->when($forClient, fn ($q) => $q->where('visible_to_client', true))
            ->orderByDesc('occurred_at')->limit(80)->get(['id', 'title', 'description', 'occurred_at'])
            ->reverse()->values();

        $documents = $forClient
            ? Document::query()->where('legal_case_id', $case->id)->where('is_confidential', false)
                ->whereHas('activeShares', fn ($q) => $q->whereIn('client_id', $case->clients->pluck('id')))
                ->latest()->limit(60)->get(['id', 'title', 'category', 'created_at'])
            : $case->documents()->latest()->limit(60)->get(['id', 'title', 'category', 'is_confidential', 'created_at']);

        $tasks = $forClient ? collect() : $case->tasks()
            ->whereNotIn('status', [TaskStatus::Done->value, TaskStatus::Cancelled->value])
            ->with('assignee:id,name')->orderByRaw('due_date IS NULL, due_date')->limit(30)->get();

        $content = $this->pdf->render('pdf.case-file', [
            ...$this->brand(),
            'title' => __('Case file').': '.$case->title,
            'case' => $case,
            'forClient' => $forClient,
            'hearings' => $hearings,
            'next' => $next,
            'timeline' => $timeline,
            'documents' => $documents,
            'tasks' => $tasks,
        ]);

        return $this->file('case-file-'.Str::slug($case->case_number ?: ($case->reference ?: (string) $case->id)), $content);
    }

    /**
     * @return array{filename: string, content: string, mime: string}
     */
    public function appointment(Appointment $appointment, bool $forClient): array
    {
        $appointment->loadMissing([
            'lawyer:id,name,phone,email', 'lawyer.lawyerProfile:id,user_id,chamber_address,public_phone,public_email',
            'client:id,name,phone,email', 'organization:id,name,address,phone,email', 'legalCase:id,title,case_number,reference',
            'rescheduledFrom:id,starts_at',
        ]);

        $content = $this->pdf->render('pdf.appointment', [
            ...$this->brand(),
            'title' => __('Appointment').': '.$appointment->starts_at->translatedFormat('d M Y, h:i A'),
            'appointment' => $appointment,
            'forClient' => $forClient,
            'address' => $appointment->isOnline() ? null : $appointment->chamberAddress(),
        ]);

        return $this->file('appointment-'.$appointment->starts_at->format('Y-m-d-Hi'), $content);
    }

    /**
     * The lawyer's diary page for one day: hearings grouped by court (with the last order, judge, stage and the
     * client to call) and the day's confirmed appointments. Landscape, with a blank column to write the next date.
     *
     * @param  Collection<int, Hearing>  $hearings
     * @param  Collection<int, Appointment>  $appointments
     * @return array{filename: string, content: string, mime: string}
     */
    public function causeList(User $lawyer, Carbon $date, Collection $hearings, Collection $appointments, ?string $organizationName = null): array
    {
        $content = $this->pdf->render('pdf.cause-list', [
            ...$this->brand(),
            'title' => __('Cause list').': '.$date->translatedFormat('d M Y'),
            'lawyer' => $lawyer,
            'date' => $date,
            'organizationName' => $organizationName,
            'courts' => $hearings->groupBy(fn ($h) => $h->court?->name ?? __('Court not set')),
            'hearingCount' => $hearings->count(),
            'appointments' => $appointments,
        ], 'A4-L');

        return $this->file('cause-list-'.$date->toDateString(), $content);
    }

    /** @return array{site: string, logoPath: string|null} */
    private function brand(): array
    {
        $logo = Setting::get('site_logo_path');
        $path = $logo && in_array(strtolower(pathinfo((string) $logo, PATHINFO_EXTENSION)), ['png', 'jpg', 'jpeg', 'gif'], true) && Storage::disk('public')->exists($logo)
            ? Storage::disk('public')->path($logo)
            : null;

        return ['site' => PlatformNotification::siteName(), 'logoPath' => $path];
    }

    /** @return array{filename: string, content: string, mime: string} */
    private function file(string $name, string $content): array
    {
        return ['filename' => $name.'.pdf', 'content' => $content, 'mime' => 'application/pdf'];
    }
}
