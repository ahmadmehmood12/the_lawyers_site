{{-- Appointment / consultation slip attached to appointment messages (NotificationPdfs::appointment). --}}
@extends('pdf.notification-layout')
@php
    $a = $appointment;
    $docKind = $a->kind === 'consultation' ? __('Consultation') : __('Appointment');
    $footerLabel = $docKind.' · '.$a->starts_at->translatedFormat('d M Y');
    $tone = match ($a->status->value) {
        'confirmed', 'completed' => 'badge-green',
        'cancelled', 'declined', 'no_show' => 'badge-red',
        default => 'badge-amber',
    };
    $profile = $a->lawyer?->lawyerProfile;
    $lawyerContact = collect([$profile?->public_phone ?: $a->lawyer?->phone, $profile?->public_email ?: $a->lawyer?->email])->filter()->join(' · ');
    $clientName = $a->client?->name ?? $a->contact_name;
    $clientContact = collect([$a->client?->phone ?? $a->contact_phone, $a->client?->email ?? $a->contact_email])->filter()->join(' · ');
    $duration = $a->ends_at ? $a->starts_at->diffInMinutes($a->ends_at) : null;
@endphp
@section('content')
<h1>{{ $docKind }} {{ __('with :name', ['name' => $forClient ? $a->lawyer?->name : $clientName]) }}</h1>
<div class="muted">{{ __('Booking no.') }} {{ str_pad((string) $a->id, 6, '0', STR_PAD_LEFT) }} &nbsp;<span class="badge {{ $tone }}">{{ $a->status->label() }}</span></div>

<div class="callout">
    <div class="label">{{ __('Date and time') }}</div>
    <div class="big">{{ $a->starts_at->translatedFormat('l, d F Y') }}, {{ $a->starts_at->format('h:i A') }}@if ($a->ends_at) – {{ $a->ends_at->format('h:i A') }}@endif</div>
    <div class="small muted">{{ __('Pakistan time') }}@if ($duration) · {{ trans_choice(':count minute|:count minutes', $duration, ['count' => $duration]) }}@endif</div>
</div>

@if ($a->isOnline())
    <h2>{{ __('Online meeting') }}</h2>
    @if ($a->meeting_link)
        <div class="note">
            <div class="small muted">{{ str_contains($a->meeting_link, 'meet.google.com') ? __('Google Meet link') : __('Meeting link') }}</div>
            <div class="bold"><a href="{{ $a->meeting_link }}" style="color: {{ $brand['ink'] }}">{{ $a->meeting_link }}</a></div>
            <div class="small" style="margin-top: 1.5mm">{{ __('Open the link a few minutes before the start time. Use the same email address the invitation was sent to, so you can join directly.') }}</div>
        </div>
    @else
        <p class="muted">{{ __('The meeting link will be shared with you before the appointment.') }}</p>
    @endif
@else
    <h2>{{ __('Chamber address') }}</h2>
    <div class="note">
        <div class="bold">{{ $address ?: __('Ask your lawyer for the chamber address.') }}</div>
        @if ($a->organization?->name)<div class="small muted">{{ $a->organization->name }}</div>@endif
        <div class="small" style="margin-top: 1.5mm">{{ __('Please arrive 10 minutes early and bring your CNIC and any papers related to your matter.') }}</div>
    </div>
@endif

<h2>{{ __('Details') }}</h2>
<table class="facts">
    <tr><td class="k">{{ __('Lawyer') }}</td><td class="v">{{ $a->lawyer?->name }}@if ($lawyerContact)<br><span class="small muted" style="font-weight: normal">{{ $lawyerContact }}</span>@endif</td>
        <td class="k">{{ __('Client') }}</td><td class="v">{{ $clientName }}@if ($clientContact && ! $forClient)<br><span class="small muted" style="font-weight: normal">{{ $clientContact }}</span>@endif</td></tr>
    <tr><td class="k">{{ __('Type') }}</td><td class="v">{{ $a->isOnline() ? __('Online') : __('In person') }}</td>
        <td class="k">{{ __('Fee') }}</td><td class="v">{{ $a->fee ? 'PKR '.number_format((float) $a->fee) : '—' }}</td></tr>
    @if ($a->legalCase)
        <tr><td class="k">{{ __('Case') }}</td><td class="v" colspan="3">{{ $a->legalCase->title }} <span class="small muted" style="font-weight: normal">{{ $a->legalCase->case_number ?: $a->legalCase->reference }}</span></td></tr>
    @endif
    @if ($a->rescheduledFrom)
        <tr><td class="k">{{ __('Moved from') }}</td><td class="v" colspan="3">{{ $a->rescheduledFrom->starts_at->translatedFormat('d M Y, h:i A') }}</td></tr>
    @endif
    @if ($a->cancellation_reason && in_array($a->status->value, ['cancelled', 'declined'], true))
        <tr><td class="k">{{ __('Reason') }}</td><td class="v" colspan="3">{{ $a->cancellation_reason }}</td></tr>
    @endif
</table>

@if ($a->client_message)
    <h3>{{ $forClient ? __('Your message') : __('Message from the client') }}</h3>
    <div class="note">{!! nl2br(e($a->client_message)) !!}</div>
@endif
@if (! $forClient && $a->lawyer_notes)
    <h3>{{ __('Your notes') }}</h3>
    <div class="note">{!! nl2br(e($a->lawyer_notes)) !!}</div>
@endif

<p class="small muted" style="margin-top: 6mm">
    {{ $forClient
        ? __('If you cannot attend, please cancel or ask for a new time from your appointments so the slot can be offered to someone else.')
        : __('Booked through :site.', ['site' => $site]) }}
</p>
@endsection
