{{--
    Branded notification email (docs/Features/Email-Templates.md). Table layout with inline styles for
    email clients. Colours come from the brand palette ($brand, App\Services\Branding\BrandPalette::email(),
    shared by AppServiceProvider), never hardcoded. Layout options come from the template builder
    ($layout, App\Support\Notifications\EmailLayout).
    Data: site, logo, heading, greeting, intro, body_html, details (label => value), code, action_label,
    action_url, outro, notice, rtl, preheader, layout, contact, social.
--}}
@php
    $layout = array_merge(\App\Support\Notifications\EmailLayout::Defaults, $layout ?? []);
    $align = $rtl ? 'right' : 'left';
    $headerAlign = $layout['header_align'] === 'center' ? 'center' : $align;
    $brandHeader = $layout['header_style'] !== 'light';
    $logoUrl = match ($layout['logo']) {
        'none', 'name' => null,
        'custom' => $layout['logo_url'] ?? $logo ?? null,
        default => $logo ?? null,
    };
    $contact = array_filter($contact ?? []);
    $social = array_filter($social ?? []);
@endphp
<!DOCTYPE html>
<html lang="{{ $rtl ? 'ur' : 'en' }}" dir="{{ $rtl ? 'rtl' : 'ltr' }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="color-scheme" content="light">
    <title>{{ $heading }}</title>
</head>
<body style="margin:0;padding:0;background:{{ $brand['surface'] }};font-family:Inter,Segoe UI,Helvetica,Arial,sans-serif;color:{{ $brand['ink'] }};">
@if (! empty($preheader))
<div style="display:none;max-height:0;overflow:hidden;opacity:0;mso-hide:all;font-size:1px;line-height:1px;color:{{ $brand['surface'] }};">{{ $preheader }}&#8204;&nbsp;&#8204;&nbsp;&#8204;&nbsp;&#8204;&nbsp;</div>
@endif
<table role="presentation" width="100%" cellspacing="0" cellpadding="0" style="background:{{ $brand['surface'] }};padding:24px 12px;">
    <tr><td align="center">
        <table role="presentation" width="100%" cellspacing="0" cellpadding="0" style="max-width:600px;background:{{ $brand['card'] }};border:1px solid {{ $brand['rule'] }};border-radius:12px;overflow:hidden;">
            @if ($layout['logo'] !== 'none')
            <tr>
                <td style="background:{{ $brandHeader ? $brand['header'] : $brand['card'] }};padding:20px 28px;text-align:{{ $headerAlign }};">
                    @if ($logoUrl)
                        <img src="{{ $logoUrl }}" alt="{{ $site }}" height="36" style="display:inline-block;height:36px;width:auto;max-width:220px;border:0;">
                    @else
                        <span style="font-family:Georgia,'Times New Roman',serif;font-size:22px;font-weight:700;color:{{ $brandHeader ? $brand['header_text'] : $brand['ink'] }};letter-spacing:-0.3px;">{{ $site }}</span>
                    @endif
                </td>
            </tr>
            @endif
            <tr><td style="height:4px;background:{{ $brand['accent'] }};line-height:4px;font-size:0;">&nbsp;</td></tr>
            <tr>
                <td style="padding:32px 28px 8px;text-align:{{ $align }};">
                    <h1 style="margin:0 0 16px;font-family:Georgia,'Times New Roman',serif;font-size:24px;line-height:1.3;font-weight:700;color:{{ $brand['ink'] }};">{{ $heading }}</h1>
                    @if (! empty($body_html))
                        <div style="font-size:15px;line-height:1.6;color:{{ $brand['ink_soft'] }};">{!! \App\Support\Notifications\EmailLayout::inlineStyles($body_html, $brand) !!}</div>
                    @else
                        @if ($greeting)<p style="margin:0 0 12px;font-size:15px;line-height:1.6;">{{ $greeting }}</p>@endif
                        @foreach ((array) $intro as $line)
                            <p style="margin:0 0 12px;font-size:15px;line-height:1.6;color:{{ $brand['ink_soft'] }};">{{ $line }}</p>
                        @endforeach
                    @endif
                </td>
            </tr>
            @if (! empty($code))
            <tr>
                <td style="padding:4px 28px 16px;text-align:center;">
                    <div style="display:inline-block;padding:14px 26px;background:{{ $brand['ivory'] }};border:1px solid {{ $brand['rule'] }};border-radius:10px;font-family:Menlo,Consolas,monospace;font-size:32px;font-weight:700;letter-spacing:10px;color:{{ $brand['ink'] }};">{{ $code }}</div>
                </td>
            </tr>
            @endif
            @if (! empty($details) && $layout['show_details'])
            <tr>
                <td style="padding:8px 28px 8px;">
                    <table role="presentation" width="100%" cellspacing="0" cellpadding="0" style="border:1px solid {{ $brand['rule'] }};border-radius:8px;background:{{ $brand['ivory'] }};">
                        @foreach ($details as $label => $value)
                            @if (filled($value))
                            <tr>
                                <td style="padding:10px 14px;font-size:13px;color:{{ $brand['muted'] }};width:38%;vertical-align:top;border-bottom:1px solid {{ $brand['panel'] }};text-align:{{ $align }};">{{ $label }}</td>
                                <td style="padding:10px 14px;font-size:14px;font-weight:600;color:{{ $brand['ink'] }};vertical-align:top;border-bottom:1px solid {{ $brand['panel'] }};text-align:{{ $align }};">{{ $value }}</td>
                            </tr>
                            @endif
                        @endforeach
                    </table>
                </td>
            </tr>
            @endif
            @if ($action_url && $layout['show_button'])
            <tr>
                <td style="padding:20px 28px 8px;text-align:{{ $align }};">
                    <a href="{{ $action_url }}" style="display:inline-block;background:{{ $brand['button'] }};color:{{ $brand['button_text'] }};text-decoration:none;font-size:14px;font-weight:600;padding:12px 22px;border-radius:8px;">{{ filled($layout['button_label']) ? $layout['button_label'] : $action_label }}</a>
                </td>
            </tr>
            @endif
            @if ($notice)
            <tr>
                <td style="padding:16px 28px 0;">
                    <p style="margin:0;padding:12px 14px;background:{{ $brand['accent_soft'] }};border:1px solid {{ $brand['accent_rule'] }};border-radius:8px;font-size:13px;line-height:1.5;color:{{ $brand['accent_ink'] }};">{{ $notice }}</p>
                </td>
            </tr>
            @endif
            <tr>
                <td style="padding:20px 28px 28px;text-align:{{ $align }};">
                    @if (empty($body_html))
                        @foreach ((array) $outro as $line)
                            <p style="margin:0 0 10px;font-size:14px;line-height:1.6;color:{{ $brand['ink_soft'] }};">{{ $line }}</p>
                        @endforeach
                    @endif
                    @if ($layout['show_signature'])
                        <p style="margin:12px 0 0;font-size:14px;color:{{ $brand['ink_soft'] }};">{{ __('Regards,') }}<br><strong>{{ $site }}</strong></p>
                    @endif
                </td>
            </tr>
            <tr>
                <td style="background:{{ $brand['panel'] }};padding:16px 28px;font-size:12px;line-height:1.5;color:{{ $brand['muted'] }};text-align:{{ $align }};">
                    @if (filled($layout['footer_text']))
                        <p style="margin:0 0 8px;">{!! nl2br(e($layout['footer_text'])) !!}</p>
                    @endif
                    @if ($layout['show_contact'] && $contact)
                        <p style="margin:0 0 8px;">{{ implode(' · ', $contact) }}</p>
                    @endif
                    @if ($layout['show_social'] && $social)
                        <p style="margin:0 0 8px;">
                            @foreach ($social as $network => $url)
                                <a href="{{ $url }}" style="color:{{ $brand['ink_soft'] }};text-decoration:underline;margin-{{ $rtl ? 'left' : 'right' }}:10px;">{{ ucfirst($network === 'x' ? 'X' : $network) }}</a>
                            @endforeach
                        </p>
                    @endif
                    @if ($layout['show_reason'])
                        {{ __('You receive this because of your account or case on :site. Manage email and WhatsApp alerts in your notification settings.', ['site' => $site]) }}<br>
                        {{ __('Information in this message is not legal advice.') }}
                    @endif
                </td>
            </tr>
        </table>
    </td></tr>
</table>
</body>
</html>
