{{-- Lawyer's daily cause list, a diary page (NotificationPdfs::causeList). Landscape A4. --}}
@extends('pdf.notification-layout')
@php
    $docKind = __('Daily cause list');
    $footerLabel = __('Cause list of :name for :date', ['name' => $lawyer->name, 'date' => $date->translatedFormat('d M Y')]);
    $time = fn ($t) => $t ? \Illuminate\Support\Carbon::parse($t)->format('h:i A') : __('Any time');
    $serial = 0;
@endphp
@section('content')
<table style="margin-bottom: 3mm"><tr>
    <td style="width: 49%; border: none; padding: 0; vertical-align: bottom">
        <div class="muted small">{{ __('Court diary of') }}</div>
        <h1 style="margin-bottom: 0">{{ $lawyer->name }}</h1>
        @if ($organizationName)<div class="muted">{{ $organizationName }}</div>@endif
        <div style="font-size: 12pt; margin-top: 2mm" class="gold bold">{{ $date->translatedFormat('l, d F Y') }}</div>
    </td>
    <td style="width: 2%; border: none"></td>
    <td class="statcell"><div style="font-size: 18pt; font-weight: bold; color: {{ $brand['ink'] }}">{{ $hearingCount }}</div><div style="font-size: 7pt; color: {{ $brand['muted'] }}; letter-spacing: 0.8pt">{{ __('Hearings') }}</div></td>
    <td style="width: 2%; border: none"></td>
    <td class="statcell"><div style="font-size: 18pt; font-weight: bold; color: {{ $brand['ink'] }}">{{ $courts->count() }}</div><div style="font-size: 7pt; color: {{ $brand['muted'] }}; letter-spacing: 0.8pt">{{ __('Courts') }}</div></td>
    <td style="width: 2%; border: none"></td>
    <td class="statcell"><div style="font-size: 18pt; font-weight: bold; color: {{ $brand['ink'] }}">{{ $appointments->count() }}</div><div style="font-size: 7pt; color: {{ $brand['muted'] }}; letter-spacing: 0.8pt">{{ __('Appointments') }}</div></td>
</tr></table>

@if ($hearingCount === 0)
    <div class="note">{{ __('No hearings are fixed for you today.') }}</div>
@endif

@foreach ($courts as $courtName => $rows)
    <div class="court-bar">{{ $courtName }} <span class="count">· {{ trans_choice(':count hearing|:count hearings', $rows->count(), ['count' => $rows->count()]) }}</span></div>
    <table>
        <thead><tr>
            <th style="width: 3%">#</th>
            <th style="width: 7%">{{ __('Time') }}</th>
            <th style="width: 21%">{{ __('Case') }}</th>
            <th style="width: 13%">{{ __('Client') }}</th>
            <th style="width: 13%">{{ __('Judge / Room') }}</th>
            <th style="width: 12%">{{ __('Stage / Purpose') }}</th>
            <th style="width: 17%">{{ __('Last date and order') }}</th>
            <th style="width: 14%">{{ __('Next date / Remarks') }}</th>
        </tr></thead>
        <tbody>
        @foreach ($rows as $h)
            @php($serial++)
            @php($previous = $h->previousHearing)
            <tr class="{{ $loop->even ? 'alt' : '' }}">
                <td class="muted">{{ $serial }}</td>
                <td class="nowrap bold">{{ $time($h->hearing_time) }}</td>
                <td>
                    <b>{{ $h->legalCase->title }}</b>
                    <br><span class="small muted">{{ $h->legalCase->case_number ?: $h->legalCase->reference }}</span>
                    @if ($h->legalCase->fir_number)<br><span class="tiny muted">{{ __('FIR') }} {{ $h->legalCase->fir_number }}@if ($h->legalCase->police_station), {{ $h->legalCase->police_station }}@endif</span>@endif
                </td>
                <td>
                    @foreach ($h->legalCase->clients as $client)
                        <div>{{ $client->name }}</div>@if ($client->phone)<div class="tiny muted">{{ $client->phone }}</div>@endif
                    @endforeach
                    @if ($h->legalCase->clients->isEmpty())—@endif
                </td>
                <td>{{ $h->judge?->name ?? $h->judge_name ?? '—' }}@if ($h->courtroom)<br><span class="small muted">{{ __('Room') }} {{ $h->courtroom }}</span>@endif</td>
                <td>
                    @if ($h->legalCase->stage)<b>{{ $h->legalCase->stage }}</b><br>@endif
                    <span class="small">{{ $h->purpose ?: $h->hearing_type?->label() }}</span>
                    @if ($h->preparation_notes)<br><span class="tiny muted">{{ \Illuminate\Support\Str::limit($h->preparation_notes, 90) }}</span>@endif
                </td>
                <td>
                    @if ($previous)
                        <span class="small bold">{{ $previous->hearing_date->translatedFormat('d M Y') }}</span>
                        @if ($previous->order_passed)<br><span class="tiny">{{ \Illuminate\Support\Str::limit($previous->order_passed, 140) }}</span>@elseif ($previous->adjournment_reason)<br><span class="tiny muted">{{ __('Adjourned') }}: {{ \Illuminate\Support\Str::limit($previous->adjournment_reason, 100) }}</span>@endif
                    @else
                        <span class="tiny muted">{{ __('First hearing') }}</span>
                    @endif
                </td>
                <td><div class="write"></div><div class="write"></div></td>
            </tr>
        @endforeach
        </tbody>
    </table>
@endforeach

@if ($appointments->isNotEmpty())
    <h2>{{ __('Appointments today') }}</h2>
    <table>
        <thead><tr>
            <th style="width: 10%">{{ __('Time') }}</th>
            <th style="width: 24%">{{ __('Client') }}</th>
            <th style="width: 12%">{{ __('Type') }}</th>
            <th style="width: 38%">{{ __('Where') }}</th>
            <th style="width: 16%">{{ __('Remarks') }}</th>
        </tr></thead>
        <tbody>
        @foreach ($appointments as $a)
            <tr class="{{ $loop->even ? 'alt' : '' }}">
                <td class="nowrap bold">{{ $a->starts_at->format('h:i A') }}</td>
                <td>{{ $a->client?->name ?? $a->contact_name }}@if ($a->client?->phone ?? $a->contact_phone)<br><span class="tiny muted">{{ $a->client?->phone ?? $a->contact_phone }}</span>@endif</td>
                <td>{{ $a->isOnline() ? __('Online') : __('In person') }}</td>
                <td class="small">{{ $a->isOnline() ? ($a->meeting_link ?: __('Link not set yet')) : ($a->chamberAddress() ?: __('Chamber')) }}</td>
                <td><div class="write"></div></td>
            </tr>
        @endforeach
        </tbody>
    </table>
@endif

<p class="tiny muted" style="margin-top: 5mm">{{ __('Confidential, for the advocate and the chambers only. Times are Pakistan time; confirm the cause list of each court on the day.') }}</p>
@endsection
