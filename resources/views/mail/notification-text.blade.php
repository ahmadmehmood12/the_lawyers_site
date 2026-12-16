{{ $heading }}

@if (! empty($body_html)){{ \App\Support\Notifications\EmailLayout::plainText($body_html) }}
@else
@if ($greeting){{ $greeting }}

@endif
@foreach ((array) $intro as $line){{ $line }}
@endforeach
@endif
@if (! empty($code))

{{ $code }}

@endif

@if (($layout['show_details'] ?? true))
@foreach ($details as $label => $value)@if (filled($value)){{ $label }}: {{ $value }}
@endif
@endforeach
@endif
@if ($action_url && ($layout['show_button'] ?? true))

{{ filled($layout['button_label'] ?? null) ? $layout['button_label'] : $action_label }}: {{ $action_url }}
@endif
@if ($notice)

{{ $notice }}
@endif

@if (empty($body_html))
@foreach ((array) $outro as $line){{ $line }}
@endforeach
@endif
@if (($layout['show_signature'] ?? true))

{{ __('Regards,') }}
{{ $site }}
@endif
@if (filled($layout['footer_text'] ?? null))

{{ $layout['footer_text'] }}
@endif
