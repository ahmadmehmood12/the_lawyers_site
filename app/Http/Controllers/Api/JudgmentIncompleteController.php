<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\ReportedJudgment;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * For the scrapers' automatic backfill on every run: one court's judgments that still lack the
 * court's PDF link, the stored PDF file or the extracted page text + keywords. The scraper then
 * re-sends the metadata (fills pdf_path), uploads the file and the text. See docs/judgment-automation.md.
 */
class JudgmentIncompleteController extends Controller
{
    public function __invoke(Request $request): JsonResponse
    {
        $data = $request->validate(['court' => ['required', 'string', Rule::in(array_keys(ReportedJudgment::COURTS))]]);

        $rows = ReportedJudgment::query()
            ->where('court', $data['court'])
            ->where(fn ($query) => $query
                ->whereNull('pdf_path')->orWhere('pdf_path', '')
                ->orWhereNull('stored_pdf_path')->orWhere('stored_pdf_path', '')
                ->orWhereNull('text_extracted_at'))
            ->orderBy('id')
            ->get(['id', 'case_number', 'title', 'decision_date', 'pdf_path', 'source_pdf_url', 'stored_pdf_path', 'text_extracted_at', 'extraction_status'])
            ->map(fn (ReportedJudgment $judgment) => [
                'id' => $judgment->id,
                'case_number' => $judgment->case_number,
                'title' => $judgment->title,
                'decision_date' => $judgment->decision_date?->toDateString(),
                'pdf_path' => $judgment->pdf_path ?: null,
                'source_pdf_url' => $judgment->source_pdf_url ?: null,
                'needs_pdf_link' => blank($judgment->pdf_path),
                'needs_file' => blank($judgment->stored_pdf_path),
                'needs_text' => $judgment->text_extracted_at === null,
                'extraction_status' => $judgment->extraction_status,
            ]);

        return response()->json(['count' => $rows->count(), 'judgments' => $rows->values()]);
    }
}
