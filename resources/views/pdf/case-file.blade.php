{{-- Case file attached to hearing messages (NotificationPdfs::caseFile). $forClient = client copy (portal-visible data only). --}}
@extends('pdf.notification-layout')
@php
    $docKind = __('Case file');
    $footerLabel = $forClient ? __('Case file prepared for the client') : __('Case file, confidential, chambers use');
    $date = fn ($d) => $d ? $d->translatedFormat('d M Y') : '—';
    $time = fn ($t) => $t ? \Illuminate\Support\Carbon::parse($t)->format('h:i A') : '';
    $statusTone = fn ($s) => match ($s?->value) {
        'held', 'decided', 'completed', 'disposed' => 'badge-green',
        'cancelled', 'dismissed' => 'badge-red',
        'rescheduled', 'adjourned' => 'badge-amber',
        default => '',
    };
    $judge = $case->judge?->name ?? $case->judge_name;
    $facts = array_filter([
        __('Case number') => $case->case_number,
        __('Reference') => $case->reference,
        __('Case type') => $case->case_type?->label(),
        __('Status') => $case->status?->label(),
        __('Stage') => $case->stage,
        __('Priority') => $forClient ? null : $case->priority?->label(),
        __('Court') => $case->court?->name,
        __('Judge') => $judge,
        __('Courtroom') => $case->courtroom,
        __('District') => $case->district?->name,
        __('Filing date') => $case->filing_date ? $date($case->filing_date) : null,
        __('Filing year') => $case->filing_date ? null : $case->filing_year,
        __('FIR number') => $case->fir_number,
        __('Police station') => $case->police_station,
        __('FIR date') => $case->fir_date ? $date($case->fir_date) : null,
        __('Sections') => $case->legal_sections,
        __('Bail status') => $case->bail_status,
        __('Decided on') => $case->decided_on ? $date($case->decided_on) : null,
        __('Outcome') => $case->outcome,
        __('Professional fee') => $forClient || ! $case->professional_fee ? null : 'PKR '.number_format((float) $case->professional_fee),
    ], fn ($v) => filled($v));
    $factRows = array_chunk($facts, 2, true);
    $summary = $forClient ? $case->client_summary : ($case->description ?: $case->client_summary);
@endphp
@section('content')
<h1>{{ $case->title }}</h1>
<div class="muted">
    {{ $case->case_number ?: $case->reference }}
    @if ($case->court) · {{ $case->court->name }} @endif
    @if ($case->status) &nbsp;<span class="badge {{ $statusTone($case->status) }}">{{ $case->status->label() }}</span> @endif
</div>

@if ($next)
    <div class="callout">
        <div class="label">{{ __('Next hearing') }}</div>
        <div class="big">{{ $next->hearing_date->translatedFormat('l, d F Y') }}@if ($next->hearing_time), {{ $time($next->hearing_time) }}@endif</div>
        <div>{{ $next->court?->name ?? $case->court?->name }}@if ($next->courtroom) · {{ __('Room') }} {{ $next->courtroom }}@endif @if ($next->judge?->name ?? $next->judge_name) · {{ $next->judge?->name ?? $next->judge_name }}@endif</div>
        @if ($next->purpose || $next->hearing_type)<div class="small muted">{{ __('Purpose') }}: {{ $next->purpose ?: $next->hearing_type?->label() }}</div>@endif
        @if ($forClient)<div class="small" style="margin-top: 1.5mm">{{ __('Please reach the court at least 30 minutes early with your CNIC and any documents your lawyer asked for.') }}</div>@endif
    </div>
@endif

<h2>{{ __('Case details') }}</h2>
<table class="facts">
    @foreach ($factRows as $row)
        <tr>
            @foreach ($row as $label => $value)
                <td class="k">{{ $label }}</td><td class="v">{{ $value }}</td>
            @endforeach
            @if (count($row) === 1)<td class="k"></td><td class="v"></td>@endif
        </tr>
    @endforeach
</table>

@if ($case->parties->isNotEmpty())
    <h2>{{ __('Parties') }}</h2>
    <table>
        <thead><tr><th style="width: 18%">{{ __('Role') }}</th><th style="width: 34%">{{ __('Name') }}</th><th style="width: 28%">{{ __('Counsel') }}</th><th style="width: 20%">{{ __('Side') }}</th></tr></thead>
        <tbody>
        @foreach ($case->parties->sortBy('sort_order') as $i => $party)
            <tr class="{{ $loop->even ? 'alt' : '' }}">
                <td>{{ $party->role?->label() }}</td>
                <td class="bold">{{ $party->name }}@if ($party->father_name)<br><span class="small muted">{{ __('s/o, d/o') }} {{ $party->father_name }}</span>@endif</td>
                <td>{{ $party->counsel_name ?: '—' }}</td>
                <td>{{ $party->is_our_side ? __('Our client') : __('Other side') }}</td>
            </tr>
        @endforeach
        </tbody>
    </table>
@endif

<h2>{{ __('Counsel and client') }}</h2>
<table>
    <thead><tr><th style="width: 50%">{{ __('Advocates') }}</th><th style="width: 50%">{{ __('Clients') }}</th></tr></thead>
    <tbody><tr>
        <td>
            @forelse ($case->lawyers as $lawyer)
                <div class="bold">{{ $lawyer->name }}</div>
                <div class="small muted">{{ collect([$lawyer->phone, $lawyer->email])->filter()->join(' · ') }}</div>
            @empty — @endforelse
            <div class="small muted" style="margin-top: 1mm">{{ $case->organization?->name }}@if ($case->organization?->address) · {{ $case->organization->address }}@endif</div>
        </td>
        <td>
            @forelse ($case->clients as $client)
                <div class="bold">{{ $client->name }}</div>
                @unless ($forClient)<div class="small muted">{{ collect([$client->phone, $client->email])->filter()->join(' · ') }}</div>@endunless
            @empty — @endforelse
        </td>
    </tr></tbody>
</table>

@if (filled($summary))
    <h2>{{ __('Summary') }}</h2>
    <div class="note">{!! nl2br(e($summary)) !!}</div>
@endif

<h2>{{ __('Hearing history') }} <span class="small">({{ $hearings->count() }})</span></h2>
@if ($hearings->isEmpty())
    <p class="muted">{{ __('No hearings recorded yet.') }}</p>
@else
    <table>
        <thead><tr>
            <th style="width: 4%">#</th>
            <th style="width: 15%">{{ __('Date') }}</th>
            <th style="width: 22%">{{ __('Court / Judge') }}</th>
            <th style="width: 17%">{{ __('Purpose') }}</th>
            <th style="width: 12%">{{ __('Status') }}</th>
            <th style="width: 30%">{{ __('Proceedings and order') }}</th>
        </tr></thead>
        <tbody>
        @foreach ($hearings as $h)
            <tr class="{{ $loop->even ? 'alt' : '' }}">
                <td class="muted">{{ $loop->iteration }}</td>
                <td class="nowrap"><b>{{ $date($h->hearing_date) }}</b>@if ($h->hearing_time)<br><span class="small muted">{{ $time($h->hearing_time) }}</span>@endif</td>
                <td>{{ $h->court?->name ?? '—' }}@if ($h->judge?->name ?? $h->judge_name)<br><span class="small muted">{{ $h->judge?->name ?? $h->judge_name }}</span>@endif @if ($h->courtroom)<br><span class="small muted">{{ __('Room') }} {{ $h->courtroom }}</span>@endif</td>
                <td>{{ $h->purpose ?: $h->hearing_type?->label() }}</td>
                <td><span class="badge {{ $statusTone($h->status) }}">{{ $h->status?->label() }}</span></td>
                <td>
                    @if ($h->order_passed)<div><b>{{ __('Order') }}:</b> {{ \Illuminate\Support\Str::limit($h->order_passed, 400) }}</div>@endif
                    @if (! $forClient && $h->proceedings)<div class="small">{{ \Illuminate\Support\Str::limit($h->proceedings, 300) }}</div>@endif
                    @if ($h->adjournment_reason)<div class="small muted">{{ __('Adjourned') }}: {{ $h->adjournment_reason }}</div>@endif
                    @if ($h->next_hearing_date)<div class="small gold">{{ __('Next date') }}: {{ $date($h->next_hearing_date) }}</div>@endif
                    @if ($forClient && $h->client_note)<div class="small">{{ $h->client_note }}</div>@endif
                    @if ($h->cancellation_reason)<div class="small muted">{{ __('Cancelled') }}: {{ $h->cancellation_reason }}</div>@endif
                    @if ($h->reschedule_reason && ! $forClient)<div class="small muted">{{ __('Rescheduled') }}: {{ $h->reschedule_reason }}</div>@endif
                </td>
            </tr>
        @endforeach
        </tbody>
    </table>
@endif

@if ($timeline->isNotEmpty())
    <h2>{{ __('Case timeline') }}</h2>
    <table class="timeline">
        @foreach ($timeline as $event)
            <tr>
                <td class="when">{{ $event->occurred_at->translatedFormat('d M Y') }}<br><span class="tiny">{{ $event->occurred_at->format('h:i A') }}</span></td>
                <td class="what"><b>{{ $event->title }}</b>@if ($event->description)<br><span class="small muted">{{ \Illuminate\Support\Str::limit($event->description, 300) }}</span>@endif</td>
            </tr>
        @endforeach
    </table>
@endif

@if ($documents->isNotEmpty())
    <h2>{{ __('Documents on file') }}</h2>
    <table>
        <thead><tr><th style="width: 60%">{{ __('Document') }}</th><th style="width: 22%">{{ __('Category') }}</th><th style="width: 18%">{{ __('Added') }}</th></tr></thead>
        <tbody>
        @foreach ($documents as $doc)
            <tr class="{{ $loop->even ? 'alt' : '' }}">
                <td>{{ $doc->title }}@if (! $forClient && $doc->is_confidential) <span class="badge badge-red">{{ __('Confidential') }}</span>@endif</td>
                <td>{{ $doc->category?->label() }}</td>
                <td class="nowrap">{{ $date($doc->created_at) }}</td>
            </tr>
        @endforeach
        </tbody>
    </table>
@endif

@if ($tasks->isNotEmpty())
    <h2>{{ __('Open tasks') }}</h2>
    <table>
        <thead><tr><th style="width: 55%">{{ __('Task') }}</th><th style="width: 25%">{{ __('Assigned to') }}</th><th style="width: 20%">{{ __('Due') }}</th></tr></thead>
        <tbody>
        @foreach ($tasks as $task)
            <tr class="{{ $loop->even ? 'alt' : '' }}"><td>{{ $task->title }}</td><td>{{ $task->assignee?->name ?? '—' }}</td><td class="nowrap">{{ $task->due_date ? $date(\Illuminate\Support\Carbon::parse($task->due_date)) : '—' }}</td></tr>
        @endforeach
        </tbody>
    </table>
@endif

<p class="small muted" style="margin-top: 6mm">
    @if ($forClient)
        {{ __('This file was prepared for you by your advocate through :site. It contains personal case details: please keep it safe and do not forward it.', ['site' => $site]) }}
    @else
        {{ __('Confidential: prepared for the chambers. Internal notes and strategy are not included in this file.') }}
    @endif
</p>
@endsection
