{{-- Letterhead layout for the PDFs attached to notifications (App\Services\Pdf\NotificationPdfs). mPDF-friendly CSS only. --}}
@php($rtl = app()->getLocale() === 'ur')
@php($start = $rtl ? 'right' : 'left')
@php($end = $rtl ? 'left' : 'right')
<html dir="{{ $rtl ? 'rtl' : 'ltr' }}" lang="{{ app()->getLocale() }}">
<head>
<meta charset="utf-8">
<style>
    body { font-family: dejavusans; font-size: 9.5pt; color: #0f1e36; line-height: 1.35; }
    .muted { color: #5b6b85; }
    .small { font-size: 8pt; }
    .tiny { font-size: 7pt; }
    .bold { font-weight: bold; }
    .gold { color: #8a6418; }
    .end { text-align: {{ $end }}; }
    .center { text-align: center; }
    .nowrap { white-space: nowrap; }

    .letterhead { width: 100%; border-bottom: 2pt solid #b8892b; padding-bottom: 2.5mm; margin-bottom: 4mm; }
    .letterhead td { vertical-align: middle; border: none; padding: 0; }
    .site { font-size: 14pt; font-weight: bold; color: #0f1e36; }
    .doc-kind { font-size: 8pt; font-weight: bold; letter-spacing: {{ $rtl ? '0' : '1.5pt' }}; color: #8a6418; text-transform: uppercase; }

    h1 { font-size: 16pt; margin: 0 0 1mm; color: #0f1e36; }
    h2 { font-size: 10.5pt; margin: 5mm 0 2mm; padding: 1.2mm 2.5mm; color: #ffffff; background-color: #0f1e36; }
    h3 { font-size: 9.5pt; margin: 3mm 0 1.5mm; color: #0f1e36; }

    table { width: 100%; border-collapse: collapse; }
    th { background-color: #e8edf5; color: #0f1e36; font-weight: bold; font-size: 8pt; text-align: {{ $start }}; padding: 1.8mm 2mm; border-bottom: 1pt solid #0f1e36; }
    td { border-bottom: 0.4pt solid #c3d0e3; padding: 1.8mm 2mm; vertical-align: top; font-size: 8.8pt; text-align: {{ $start }}; }
    tr.alt td { background-color: #f7f9fc; }

    .facts td { border-bottom: 0.4pt solid #dfe6f0; padding: 1.5mm 2mm; }
    .facts td.k { width: 22%; color: #5b6b85; font-size: 8pt; }
    .facts td.v { width: 28%; font-weight: bold; }

    .callout { border: 1pt solid #b8892b; background-color: #fbf6ea; padding: 3mm 4mm; margin: 2mm 0 3mm; }
    .callout .label { font-size: 7.5pt; font-weight: bold; letter-spacing: {{ $rtl ? '0' : '1pt' }}; color: #8a6418; text-transform: uppercase; }
    .callout .big { font-size: 13pt; font-weight: bold; color: #0f1e36; }
    .note { border-{{ $start }}: 2pt solid #b8892b; background-color: #f7f9fc; padding: 2.5mm 3mm; margin: 2mm 0; }

    .badge { font-size: 7.5pt; font-weight: bold; padding: 0.6mm 2mm; border: 0.6pt solid #0f1e36; color: #0f1e36; }
    .badge-green { border-color: #1b754b; color: #1b754b; }
    .badge-red { border-color: #b42318; color: #b42318; }
    .badge-amber { border-color: #b8892b; color: #8a6418; }

    .timeline td.when { width: 22%; color: #5b6b85; font-size: 8pt; border-{{ $end }}: 1.5pt solid #b8892b; }
    .timeline td.what { padding-{{ $start }}: 4mm; }

    td.statcell { width: 15%; border: 0.8pt solid #c3d0e3; border-top: 2pt solid #b8892b; background-color: #f7f9fc; padding: 2.5mm 2mm; text-align: center; vertical-align: middle; }
    td.statcell .n { font-size: 17pt; font-weight: bold; color: #0f1e36; }
    td.statcell .l { font-size: 7pt; color: #5b6b85; text-transform: uppercase; letter-spacing: 0.8pt; }

    .court-bar { background-color: #0f1e36; color: #ffffff; padding: 1.6mm 3mm; font-weight: bold; font-size: 9.5pt; margin-top: 4mm; }
    .court-bar .count { color: #e9c77b; font-weight: normal; font-size: 8pt; }
    .write { border-bottom: 0.4pt dotted #8a99b3; height: 7mm; }

    .footer td { border: none; border-top: 0.6pt solid #c3d0e3; font-size: 7pt; color: #5b6b85; padding-top: 1.5mm; }
</style>
</head>
<body>
<htmlpagefooter name="docfooter">
    <table class="footer"><tr>
        <td>{{ $site }} · {{ $footerLabel ?? '' }}</td>
        <td class="end">{{ __('Page') }} {PAGENO} / {nbpg}</td>
    </tr></table>
</htmlpagefooter>
<sethtmlpagefooter name="docfooter" value="on" />

<table class="letterhead"><tr>
    <td style="width: 60%">
        @if ($logoPath)<img src="{{ $logoPath }}" style="height: 11mm; vertical-align: middle" alt="">&nbsp;&nbsp;@endif
        <span class="site">{{ $site }}</span>
    </td>
    <td class="end" style="width: 40%">
        <div class="doc-kind">{{ $docKind ?? '' }}</div>
        <div class="tiny muted">{{ __('Generated :date', ['date' => now()->translatedFormat('d M Y, h:i A')]) }}</div>
    </td>
</tr></table>

@yield('content')
</body>
</html>
