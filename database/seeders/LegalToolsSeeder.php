<?php

namespace Database\Seeders;

use App\Models\LegalAct;
use App\Models\LegalGuide;
use App\Models\LegalRule;
use App\Models\LegalSection;
use App\Models\LegalTerm;
use Illuminate\Database\Seeder;

/**
 * Starter Legal Tools content (docs/Modules/Legal-Tools.md): dictionary, practice guides, the statute
 * library and calculator rules from database/seeders/data/legal_tools.
 *
 * Accuracy gate: on a local machine content is seeded PUBLISHED for the demo; everywhere else it is
 * seeded UNDER REVIEW, so nothing reaches lawyers until a legal reviewer approves it in Admin → Legal
 * Tools. Court-fee and transfer-charge rules are DRAFT templates without amounts in every environment.
 * Create-if-missing only: re-running never overwrites what an admin edited.
 */
class LegalToolsSeeder extends Seeder
{
    public function run(): void
    {
        $auto = app()->environment('local') ? 'published' : 'under_review';
        $dir = database_path('seeders/data/legal_tools');
        $stamp = fn (string $status) => $status === 'published' ? ['published_at' => now(), 'reviewed_at' => now()] : [];

        foreach ([...require $dir.'/terms_family_civil.php', ...require $dir.'/terms_criminal_property.php'] as $term) {
            LegalTerm::query()->firstOrCreate(['slug' => $term['slug']], $term + ['status' => $auto] + $stamp($auto));
        }

        foreach (require $dir.'/guides.php' as $guide) {
            LegalGuide::query()->firstOrCreate(['slug' => $guide['slug']], $guide + ['status' => $auto] + $stamp($auto));
        }

        foreach (require $dir.'/acts.php' as $i => $data) {
            $sections = $data['sections'];
            unset($data['sections']);
            $act = LegalAct::query()->firstOrCreate(['slug' => $data['slug']], $data + ['sort_order' => $i, 'status' => $auto] + $stamp($auto));
            foreach ($sections as $section) {
                LegalSection::query()->firstOrCreate(
                    ['legal_act_id' => $act->id, 'number' => $section['number']],
                    $section + ['sort_key' => LegalSection::sortKeyFor($section['number']), 'status' => $auto] + $stamp($auto),
                );
            }
        }

        foreach (require $dir.'/rules.php' as $i => $rule) {
            $status = match ($rule['seed_status']) {
                'auto' => $auto,
                'published' => 'published',
                default => 'draft',
            };
            unset($rule['seed_status']);
            LegalRule::query()->firstOrCreate(
                ['kind' => $rule['kind'], 'jurisdiction' => $rule['jurisdiction'], 'code' => $rule['code']],
                $rule + ['sort_order' => $rule['sort_order'] ?? 10 + $i, 'status' => $status] + $stamp($status),
            );
        }
    }
}
