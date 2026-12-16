@extends('pdf.layout')
@section('content')
@php($fmt = fn ($v, $f = null) => \App\Services\LegalTools\CalculationReport::format($v, $f))
<div class="brand">
    <table><tr>
        <td style="border:none; padding:0"><h1>{{ \App\Notifications\PlatformNotification::siteName() }}</h1><div class="muted small">{{ __('Legal Tools') }}</div></td>
        <td style="border:none; padding:0" class="right small muted">{{ __('Generated') }}: {{ $generated_at }}@if ($prepared_by)<br>{{ __('Prepared by') }}: {{ $prepared_by }}@endif</td>
    </tr></table>
</div>

<h1>{{ $title }}</h1>
<div class="muted">{{ $tool }}@if ($reference) · {{ __('Reference') }}: {{ $reference }}@endif</div>

@if (($result['status'] ?? 'ok') !== 'ok')
<p class="box" style="margin-top:4mm; border-color:{{ $brand['accent'] }}"><b>{{ $result['status'] === 'no_rule' ? __('Manual verification required') : __('Review by a lawyer required') }}</b></p>
@endif

@if (! empty($result['headline']))
<table style="margin-top:4mm"><tr>
    <td class="box" style="width:100%"><span class="muted small">{{ $result['headline']['label'] }}</span><br><span style="font-size:15pt; font-weight:bold">{{ $fmt($result['headline']['value'], $result['headline']['format']) }}</span>@if (! empty($result['headline']['caption']))<br><span class="small muted">{{ $result['headline']['caption'] }}</span>@endif</td>
</tr></table>
@endif

@if (! empty($result['summary']))
<table style="margin-top:3mm">
    @foreach ($result['summary'] as $item)
    <tr><td style="width:55%">{{ $item['label'] }}</td><td class="right"><b>{{ $fmt($item['value'], $item['format']) }}</b></td></tr>
    @endforeach
</table>
@endif

@if (! empty($inputs))
<h2>{{ __('Inputs') }}</h2>
<table>
    @foreach ($inputs as $line)
    <tr><td style="width:40%">{{ $line['label'] }}</td><td>
        @if (! empty($line['items']))
            @foreach ($line['items'] as $item)
                <div>{{ $loop->iteration }}. {{ collect($item)->map(fn ($p) => $p['label'].': '.$p['value'])->implode(' · ') }}</div>
            @endforeach
        @else
            {{ $line['value'] }}
        @endif
    </td></tr>
    @endforeach
</table>
@endif

@foreach ($result['tables'] ?? [] as $table)
<h2>{{ $table['title'] }}</h2>
<table>
    <tr>@foreach ($table['columns'] as $col)<th @class(['right' => ($col['align'] ?? null) === 'end'])>{{ $col['label'] }}</th>@endforeach</tr>
    @foreach ($table['rows'] as $row)
    <tr>@foreach ($table['columns'] as $col)<td @class(['right' => ($col['align'] ?? null) === 'end'])>{{ $fmt($row[$col['key']] ?? null, $col['format'] ?? null) }}</td>@endforeach</tr>
    @endforeach
    @if (! empty($table['footer']))
    <tr class="total">@foreach ($table['columns'] as $col)<td @class(['right' => ($col['align'] ?? null) === 'end'])>{{ array_key_exists($col['key'], $table['footer']) ? $fmt($table['footer'][$col['key']], $loop->first ? null : ($col['format'] ?? null)) : '' }}</td>@endforeach</tr>
    @endif
</table>
@endforeach

@if (! empty($result['warnings']))
<h2>{{ __('Warnings') }}</h2>
@foreach ($result['warnings'] as $w)<p class="box small" style="margin:0 0 2mm">{{ $w['text'] }}</p>@endforeach
@endif

@foreach ($result['explanations'] ?? [] as $e)
<h2>{{ $e['title'] }}</h2>
<p class="small">{!! nl2br(e($e['body'])) !!}</p>
@endforeach

@if (! empty($result['steps']))
<h2>{{ __('How it was calculated') }}</h2>
<table>@foreach ($result['steps'] as $s)<tr><td style="width:30%"><b>{{ $s['label'] }}</b></td><td>{{ $s['detail'] }}</td></tr>@endforeach</table>
@endif

@if (! empty($result['notes']))
<h2>{{ __('Notes') }}</h2>
@foreach ($result['notes'] as $n)<p class="small" style="margin:0 0 1.5mm">• {{ $n }}</p>@endforeach
@endif

@if (! empty($result['rules']))
<h2>{{ __('Rules applied') }}</h2>
<table>
    <tr><th>{{ __('Rule') }}</th><th>{{ __('Jurisdiction') }}</th><th>{{ __('Provision / source') }}</th><th>{{ __('In force from') }}</th></tr>
    @foreach ($result['rules'] as $r)
    <tr><td>{{ $r['name'] }}@if ($r['outdated'] ?? false) <span class="badge">{{ __('Review due') }}</span>@endif</td><td>{{ $r['jurisdiction_label'] }}</td><td>{{ collect([$r['provision'] ?? null, $r['schedule'] ?? null, $r['source'] ?? null])->filter()->implode('; ') }}</td><td>{{ $fmt($r['effective_from'] ?? null, 'date') }}</td></tr>
    @endforeach
</table>
@endif

@if (! empty($result['references']))
<h2>{{ __('Legal references') }}</h2>
@foreach ($result['references'] as $ref)<p class="small" style="margin:0 0 1.5mm"><b>{{ $ref['label'] }}</b>@if ($ref['detail']) — {{ $ref['detail'] }}@endif</p>@endforeach
@endif

<p class="box small muted" style="margin-top:8mm"><b>{{ __('Disclaimer') }}:</b> {{ $result['disclaimer'] ?? '' }}</p>
@endsection
