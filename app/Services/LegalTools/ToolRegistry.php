<?php

namespace App\Services\LegalTools;

use App\Services\LegalTools\Tools\CourtFeeTool;
use App\Services\LegalTools\Tools\CustodyTool;
use App\Services\LegalTools\Tools\DamagesTool;
use App\Services\LegalTools\Tools\InheritanceTool;
use App\Services\LegalTools\Tools\InterestTool;
use App\Services\LegalTools\Tools\LandConverterTool;
use App\Services\LegalTools\Tools\LegalTool;
use App\Services\LegalTools\Tools\LimitationTool;
use App\Services\LegalTools\Tools\MaintenanceTool;
use App\Services\LegalTools\Tools\NoticeDeadlineTool;
use App\Services\LegalTools\Tools\PropertyDistributionTool;
use App\Services\LegalTools\Tools\PropertyTransferTool;
use App\Services\LegalTools\Tools\PropertyValueTool;

/**
 * Every Legal Tools calculator, in display order, and the six landing-page categories
 * (docs/Modules/Legal-Tools.md). Add a tool here and it appears on the web, in the API and the app.
 */
class ToolRegistry
{
    /** @var list<class-string<LegalTool>> */
    public const TOOLS = [
        PropertyValueTool::class,
        LandConverterTool::class,
        PropertyDistributionTool::class,
        PropertyTransferTool::class,
        InheritanceTool::class,
        MaintenanceTool::class,
        CustodyTool::class,
        CourtFeeTool::class,
        LimitationTool::class,
        InterestTool::class,
        NoticeDeadlineTool::class,
        DamagesTool::class,
    ];

    /** Tools shown as "popular" before a member has used any. */
    public const POPULAR = ['inheritance', 'court-fee', 'land-converter', 'limitation', 'property-transfer', 'maintenance-worksheet'];

    /** @return list<LegalTool> */
    public function all(): array
    {
        return array_map(fn (string $class) => app($class), self::TOOLS);
    }

    public function find(string $key): ?LegalTool
    {
        foreach ($this->all() as $tool) {
            if ($tool->key() === $key) {
                return $tool;
            }
        }

        return null;
    }

    public function findOrFail(string $key): LegalTool
    {
        return $this->find($key) ?? abort(404);
    }

    /** @return list<string> */
    public function keys(): array
    {
        return array_map(fn (LegalTool $t) => $t->key(), $this->all());
    }

    /** @return list<array{key: string, name: string, description: string, icon: string}> */
    public static function categories(): array
    {
        return [
            ['key' => 'property', 'name' => __('Property & land calculators'), 'description' => __('Value, convert, split and transfer property.'), 'icon' => 'map'],
            ['key' => 'inheritance', 'name' => __('Inheritance & Wirasat'), 'description' => __('Islamic shares of heirs with explanations.'), 'icon' => 'git-fork'],
            ['key' => 'family', 'name' => __('Family law'), 'description' => __('Haq Mehr, Talaq, Khula, dissolution, custody and maintenance.'), 'icon' => 'users'],
            ['key' => 'court', 'name' => __('Court & legal fee calculators'), 'description' => __('Court fee, limitation, interest, notices and damages.'), 'icon' => 'gavel'],
            ['key' => 'dictionary', 'name' => __('Legal dictionary'), 'description' => __('English and Urdu legal terms explained.'), 'icon' => 'book-a'],
            ['key' => 'reference', 'name' => __('Legal reference & guides'), 'description' => __('Pakistani statutes, sections and practice guides.'), 'icon' => 'library'],
        ];
    }

    /** @return list<array<string, mixed>> */
    public function summaries(): array
    {
        return array_map(fn (LegalTool $t) => $t->summary(), $this->all());
    }
}
