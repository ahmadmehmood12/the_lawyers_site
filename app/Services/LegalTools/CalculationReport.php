<?php

namespace App\Services\LegalTools;

use App\Models\User;
use App\Services\LegalTools\Tools\LegalTool;
use App\Services\Pdf\PdfRenderer;
use Carbon\Carbon;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Response;

/**
 * Site-branded PDF (site name from Admin, Settings) of a calculator result: inputs, result, steps, references, the rules
 * applied and the disclaimer. Names, matter details and the reference are left out unless the member
 * explicitly ticks "include names and matter details".
 */
class CalculationReport
{
    public function __construct(private PdfRenderer $pdf) {}

    /**
     * @param  array<string, mixed>  $input
     * @param  array<string, mixed>  $result
     * @param  array{title: string, include_personal?: bool, reference?: ?string, user?: ?User, saved_at?: ?string}  $meta
     */
    public function download(LegalTool $tool, array $input, array $result, array $meta): Response
    {
        $personal = (bool) ($meta['include_personal'] ?? false);

        return $this->pdf->download('pdf.legal-calculation', [
            'title' => $meta['title'],
            'tool' => $tool->name(),
            'inputs' => $tool->inputSummary($input, $personal),
            'result' => $result,
            'reference' => $personal ? ($meta['reference'] ?? null) : null,
            'prepared_by' => $personal ? $meta['user']?->name : null,
            'generated_at' => now()->format('d M Y, h:i A'),
        ], Str::slug($tool->key().'-'.now()->format('Ymd-His')).'.pdf', true);
    }

    /** One value in a result format, as text (used by the PDF view). */
    public static function format(mixed $value, ?string $format): string
    {
        if ($value === null || $value === '') {
            return '—';
        }

        return match ($format) {
            'money' => Money::format((float) $value),
            'percent' => rtrim(rtrim(number_format((float) $value, 4, '.', ','), '0'), '.').'%',
            'number', 'area' => rtrim(rtrim(number_format((float) $value, 4, '.', ','), '0'), '.'),
            'days' => trans_choice(':count day|:count days', (int) $value, ['count' => (int) $value]),
            'date' => rescue(fn () => Carbon::parse((string) $value)->format('d M Y'), (string) $value, false),
            default => is_scalar($value) ? (string) $value : '',
        };
    }
}
