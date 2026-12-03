<?php

namespace App\Services\LegalTools;

/**
 * Standard calculator result rendered the same way on the web, in the mobile app and in the PDF:
 * headline figure, summary figures, tables, a chart, calculation steps, explanations, warnings,
 * notes, legal references, the rules applied and the disclaimer. Formats: money, percent, fraction,
 * number, area, date, days, text.
 */
class ResultBuilder
{
    /** @var array<string, mixed> */
    private array $result = [
        'status' => 'ok',
        'headline' => null,
        'summary' => [],
        'tables' => [],
        'chart' => null,
        'steps' => [],
        'explanations' => [],
        'warnings' => [],
        'notes' => [],
        'references' => [],
        'rules' => [],
        'disclaimer' => '',
    ];

    /** ok | manual_review (a lawyer must check) | no_rule (no published rule, manual verification). */
    public function status(string $status): self
    {
        $this->result['status'] = $status;

        return $this;
    }

    public function headline(string $label, mixed $value, string $format = 'money', ?string $caption = null): self
    {
        $this->result['headline'] = ['label' => $label, 'value' => $value, 'format' => $format, 'caption' => $caption];

        return $this;
    }

    public function figure(string $label, mixed $value, string $format = 'money', ?string $tone = null): self
    {
        $this->result['summary'][] = ['label' => $label, 'value' => $value, 'format' => $format, 'tone' => $tone];

        return $this;
    }

    /**
     * @param  list<array{key: string, label: string, format?: string, align?: string}>  $columns
     * @param  list<array<string, mixed>>  $rows
     * @param  array<string, mixed>|null  $footer
     */
    public function table(string $title, array $columns, array $rows, ?array $footer = null): self
    {
        $this->result['tables'][] = ['title' => $title, 'columns' => $columns, 'rows' => array_values($rows), 'footer' => $footer];

        return $this;
    }

    /** @param  list<array{label: string, value: float|int}>  $items */
    public function chart(string $title, array $items, string $type = 'donut', string $format = 'money'): self
    {
        $items = array_values(array_filter($items, fn ($i) => (float) $i['value'] > 0));
        $this->result['chart'] = $items ? ['title' => $title, 'type' => $type, 'format' => $format, 'items' => $items] : null;

        return $this;
    }

    public function step(string $label, string $detail): self
    {
        $this->result['steps'][] = ['label' => $label, 'detail' => $detail];

        return $this;
    }

    public function explain(string $title, string $body, ?string $tone = null): self
    {
        $this->result['explanations'][] = ['title' => $title, 'body' => $body, 'tone' => $tone];

        return $this;
    }

    public function warn(string $text, string $tone = 'warning'): self
    {
        $this->result['warnings'][] = ['tone' => $tone, 'text' => $text];

        return $this;
    }

    public function note(string $text): self
    {
        $this->result['notes'][] = $text;

        return $this;
    }

    public function reference(string $label, string $detail = '', ?string $url = null): self
    {
        $this->result['references'][] = ['label' => $label, 'detail' => $detail, 'url' => $url];

        return $this;
    }

    /** @param  array<string, mixed>  $rule  LegalRule::toCalculator() */
    public function rule(array $rule): self
    {
        $this->result['rules'][] = $rule;
        if ($rule['outdated'] ?? false) {
            $this->warn(__('The rule “:name” is past its review date. Check it against the latest notification.', ['name' => $rule['name']]));
        }

        return $this;
    }

    public function disclaimer(string $text): self
    {
        $this->result['disclaimer'] = $text;

        return $this;
    }

    /** @return array<string, mixed> */
    public function toArray(): array
    {
        return $this->result;
    }
}
