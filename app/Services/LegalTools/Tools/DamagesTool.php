<?php

namespace App\Services\LegalTools\Tools;

use App\Services\LegalTools\Money;

/** Damages / compensation claim worksheet: items by head of loss, with the evidence for each. */
class DamagesTool extends LegalTool
{
    public const HEADS = ['actual_loss', 'expense', 'loss_of_earnings', 'consequential', 'general', 'other'];

    public function key(): string
    {
        return 'damages-worksheet';
    }

    public function category(): string
    {
        return 'court';
    }

    public function name(): string
    {
        return __('Damages / compensation worksheet');
    }

    public function description(): string
    {
        return __('Build a damages claim item by item (actual loss, expenses, lost earnings, general damages) with the evidence for each, and compare it with the amount claimed.');
    }

    public function icon(): string
    {
        return 'scale';
    }

    public function about(): array
    {
        return [
            __('Compensation for breach of contract: s. 73 Contract Act, 1872 (loss arising naturally from the breach or in the parties’ contemplation; not remote or indirect loss).'),
            __('Special damages must be pleaded and proved with evidence; general damages are assessed by the court.'),
        ];
    }

    public static function headLabel(string $head): string
    {
        return match ($head) {
            'actual_loss' => __('Actual (special) loss'),
            'expense' => __('Additional expenses'),
            'loss_of_earnings' => __('Loss of earnings / profit'),
            'consequential' => __('Consequential loss'),
            'general' => __('General damages (mental agony, reputation)'),
            default => __('Other'),
        };
    }

    public function fields(): array
    {
        return [
            $this->field('money', 'claimed_amount', __('Amount claimed in the notice / plaint'), ['section' => __('Claim'), 'width' => 'half']),
            $this->field('text', 'basis', __('Basis of the claim'), ['section' => __('Claim'), 'width' => 'half', 'max' => 200, 'placeholder' => __('e.g. breach of contract, tort, defamation')]),
            $this->field('repeater', 'items', __('Heads of loss'), ['section' => __('Items'), 'required' => true, 'min_items' => 1, 'max_items' => 40, 'add_label' => __('Add item'), 'item_label' => __('Item'), 'default' => [['head' => 'actual_loss', 'description' => '', 'amount' => null, 'evidence' => '']], 'fields' => [
                $this->field('select', 'head', __('Head'), ['options' => array_map(fn ($h) => ['value' => $h, 'label' => self::headLabel($h)], self::HEADS), 'default' => 'actual_loss', 'required' => true]),
                $this->field('text', 'description', __('Description'), ['required' => true, 'max' => 200]),
                $this->field('money', 'amount', __('Amount'), ['required' => true]),
                $this->field('text', 'evidence', __('Supporting evidence'), ['max' => 200, 'placeholder' => __('e.g. invoices, bank statement, expert report')]),
            ]]),
        ];
    }

    public function calculate(array $input): array
    {
        $result = $this->result();
        $items = $input['items'];
        $total = Money::round(array_sum(array_map(fn ($i) => (float) $i['amount'], $items)));
        $byHead = [];
        foreach ($items as $i) {
            $byHead[$i['head']] = ($byHead[$i['head']] ?? 0) + (float) $i['amount'];
        }
        $unsupported = array_values(array_filter($items, fn ($i) => trim((string) $i['evidence']) === '' && $i['head'] !== 'general'));
        $special = Money::round($total - ($byHead['general'] ?? 0));

        $result->headline(__('Estimated total claim'), $total, 'money', $input['basis'] ?: null);
        $result->figure(__('Special damages (to be proved)'), $special);
        $result->figure(__('General damages (court’s assessment)'), Money::round($byHead['general'] ?? 0));
        if (($input['claimed_amount'] ?? null) !== null) {
            $diff = Money::round((float) $input['claimed_amount'] - $total);
            $result->figure(__('Amount claimed'), (float) $input['claimed_amount']);
            $result->figure($diff >= 0 ? __('Claimed above the worksheet') : __('Worksheet above the claim'), abs($diff), 'money', $diff > 0 ? 'red' : null);
            $diff > 0 && $result->warn(__('The amount claimed is :d more than the items listed. Unsupported amounts are hard to prove and may affect court fee and costs.', ['d' => Money::format($diff)]));
        }
        $result->table(__('Items'), [
            ['key' => 'head', 'label' => __('Head')], ['key' => 'description', 'label' => __('Description')],
            ['key' => 'evidence', 'label' => __('Evidence')], ['key' => 'amount', 'label' => __('Amount'), 'format' => 'money', 'align' => 'end'],
        ], array_map(fn ($i) => ['head' => self::headLabel($i['head']), 'description' => $i['description'], 'evidence' => $i['evidence'] ?: '—', 'amount' => (float) $i['amount']], $items), ['head' => __('Total'), 'amount' => $total]);
        $result->chart(__('By head of loss'), array_map(fn ($h, $v) => ['label' => self::headLabel($h), 'value' => Money::round($v)], array_keys($byHead), $byHead), 'bars');
        $unsupported && $result->warn(__(':n item(s) have no supporting evidence listed. Special damages must be proved.', ['n' => count($unsupported)]));
        $result->reference(__('Contract Act, 1872, ss. 73–74'), __('Compensation for loss caused by breach; liquidated damages and penalty'));
        $result->reference(__('Court Fees Act, 1870, s. 7(i)'), __('Ad valorem court fee on the amount claimed in money suits'));

        return $result->toArray();
    }
}
