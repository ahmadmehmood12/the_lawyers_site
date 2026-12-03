<?php

use App\Enums\PlanFeature;
use App\Models\Plan;
use Illuminate\Database\Migrations\Migration;

/**
 * Judgment PDF downloads on the retired Premium plan (kept for existing subscribers): it had no
 * row for the feature, which counts as off, while the cheaper Professional plan has it.
 * Professional, Premium and Law Firm now all download (null = unlimited).
 */
return new class extends Migration
{
    public function up(): void
    {
        Plan::query()->where('slug', 'premium')->first()
            ?->features()->updateOrCreate(['feature' => PlanFeature::JudgmentPdfDownload->value], ['limit_value' => null]);
    }

    public function down(): void
    {
        Plan::query()->where('slug', 'premium')->first()
            ?->features()->where('feature', PlanFeature::JudgmentPdfDownload->value)->delete();
    }
};
