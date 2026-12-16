<?php

namespace App\Services\LegalTools\Tools;

use App\Notifications\PlatformNotification;
use App\Services\LegalTools\Money;
use App\Services\LegalTools\ResultBuilder;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * One Legal Tools calculator (docs/Modules/Legal-Tools.md#tools). A tool describes its form as a
 * field schema (rendered by the web page, the mobile app and the PDF) and does the calculation on
 * the server. Validation rules are built from the same schema, so the form and the server agree.
 *
 * Field: {key, type, label, hint?, required?, min?, max?, step?, default?, options?, filter_by?,
 * visible_if? ({field, equals|in|truthy|falsy}), section?, width?, suffix?, personal?, placeholder?, attribute? (name in
 * validation messages when the label reads badly there), fields? (repeater), add_label?,
 * min_items?, max_items?, item_label?}. Types: money, number, integer, percent, text, textarea,
 * select, segmented, toggle, date, checkboxes, repeater.
 */
abstract class LegalTool
{
    abstract public function key(): string;

    /** property | inheritance | family | court */
    abstract public function category(): string;

    abstract public function name(): string;

    abstract public function description(): string;

    /** @return list<array<string, mixed>> */
    abstract public function fields(): array;

    /**
     * @param  array<string, mixed>  $input  validated, normalised input
     * @return array<string, mixed> ResultBuilder::toArray()
     */
    abstract public function calculate(array $input): array;

    /** Lucide icon name (web); the app maps the tool key to its own icon. */
    public function icon(): string
    {
        return 'calculator';
    }

    /** Slug of the practice guide that explains this tool's law, if any. */
    public function guide(): ?string
    {
        return null;
    }

    /** Short "what the law says" notes shown beside the form. @return list<string> */
    public function about(): array
    {
        return [];
    }

    public function disclaimer(): string
    {
        return __('This is an estimate prepared with :site Legal Tools for information only. It is not legal advice, an official government calculation or a court determination. Verify figures against the current law, notifications and schedules before relying on them.', ['site' => PlatformNotification::siteName()]);
    }

    /** Prefix of the field names being validated (e.g. "inputs."), so after() errors land on the right field. */
    private string $errorPrefix = '';

    /** Extra validation after the schema rules (e.g. percentages adding up to 100). Report errors with fail(). */
    protected function after(\Illuminate\Validation\Validator $validator, array $input): void {}

    protected function fail(\Illuminate\Validation\Validator $validator, string $field, string $message): void
    {
        $validator->errors()->add($this->errorPrefix.$field, $message);
    }

    /** @return array<string, mixed> */
    public function summary(): array
    {
        return [
            'key' => $this->key(),
            'name' => $this->name(),
            'description' => $this->description(),
            'category' => $this->category(),
            'icon' => $this->icon(),
            'guide' => $this->guide(),
        ];
    }

    /** @return array<string, mixed> */
    public function schema(): array
    {
        return $this->summary() + [
            'fields' => $this->fields(),
            'defaults' => $this->defaults(),
            'about' => $this->about(),
            'disclaimer' => $this->disclaimer(),
        ];
    }

    /** @return array<string, mixed> */
    public function defaults(): array
    {
        $defaults = [];
        foreach ($this->fields() as $field) {
            $defaults[$field['key']] = $field['default'] ?? match ($field['type']) {
                'toggle' => false,
                'repeater' => [],
                'checkboxes' => [],
                default => null,
            };
        }

        return $defaults;
    }

    /**
     * Validates against the schema (hidden fields are dropped first) and returns the normalised
     * input that is calculated and saved.
     *
     * @param  array<string, mixed>  $input
     * @return array<string, mixed>
     *
     * @throws ValidationException
     */
    public function validate(array $input, string $prefix = ''): array
    {
        $fields = $this->visibleFields($this->fields(), $input);
        $rules = [];
        $names = [];
        foreach ($fields as $field) {
            foreach ($this->rulesFor($field, $prefix.$field['key']) as $key => $r) {
                $rules[$key] = $r;
            }
            $names[$prefix.$field['key']] = $field['attribute'] ?? $field['label'];
            foreach ($field['fields'] ?? [] as $sub) {
                $names[$prefix.$field['key'].'.*.'.$sub['key']] = $sub['attribute'] ?? $sub['label'];
            }
        }

        $this->errorPrefix = $prefix;
        $data = $prefix === '' ? $input : [rtrim($prefix, '.') => $input];
        $validator = Validator::make($data, $rules, [], $names);
        $validator->after(fn ($v) => $this->after($v, $input));
        $validator->validate();

        return $this->normalise($fields, $input);
    }

    /**
     * @param  list<array<string, mixed>>  $fields
     * @param  array<string, mixed>  $input
     * @return list<array<string, mixed>>
     */
    public function visibleFields(array $fields, array $input): array
    {
        return array_values(array_filter($fields, fn ($f) => $this->isVisible($f, $input)));
    }

    /** @param  array<string, mixed>  $field
     * @param  array<string, mixed>  $input */
    protected function isVisible(array $field, array $input): bool
    {
        $cond = $field['visible_if'] ?? null;
        if (! $cond) {
            return true;
        }
        $value = $input[$cond['field']] ?? null;
        if (array_key_exists('equals', $cond)) {
            return (string) $value === (string) $cond['equals'];
        }
        if (array_key_exists('in', $cond)) {
            return in_array((string) $value, array_map('strval', $cond['in']), true);
        }
        if (array_key_exists('falsy', $cond)) {
            return ! filter_var($value, FILTER_VALIDATE_BOOL);
        }

        return filter_var($value, FILTER_VALIDATE_BOOL);
    }

    /**
     * @param  array<string, mixed>  $field
     * @return array<string, list<mixed>>
     */
    protected function rulesFor(array $field, string $key): array
    {
        $required = ($field['required'] ?? false) ? 'required' : 'nullable';
        $base = match ($field['type']) {
            'money' => ['numeric', 'min:'.($field['min'] ?? 0), 'max:'.($field['max'] ?? 1000000000000)],
            'number', 'percent' => array_values(array_filter(['numeric', isset($field['min']) ? 'min:'.$field['min'] : null, isset($field['max']) ? 'max:'.$field['max'] : null])),
            'integer' => array_values(array_filter(['integer', 'min:'.($field['min'] ?? 0), isset($field['max']) ? 'max:'.$field['max'] : 'max:1000'])),
            'text' => ['string', 'max:'.($field['max'] ?? 255)],
            'textarea' => ['string', 'max:'.($field['max'] ?? 2000)],
            'select', 'segmented' => [Rule::in(array_map(fn ($o) => (string) $o['value'], $field['options'] ?? []))],
            'toggle' => ['boolean'],
            'date' => ['date_format:Y-m-d'],
            'checkboxes' => ['array'],
            'repeater' => ['array', 'max:'.($field['max_items'] ?? 30)],
            default => ['string'],
        };
        $rules = [$key => [$required, ...$base]];
        if ($field['type'] === 'repeater' && ($field['min_items'] ?? 0) > 0) {
            $rules[$key][] = 'min:'.$field['min_items'];
        }
        if ($field['type'] === 'checkboxes') {
            $rules[$key.'.*'] = [Rule::in(array_map(fn ($o) => (string) $o['value'], $field['options'] ?? []))];
        }
        foreach ($field['fields'] ?? [] as $sub) {
            foreach ($this->rulesFor($sub, $key.'.*.'.$sub['key']) as $k => $r) {
                $rules[$k] = $r;
            }
        }

        return $rules;
    }

    /**
     * @param  list<array<string, mixed>>  $fields
     * @param  array<string, mixed>  $input
     * @return array<string, mixed>
     */
    protected function normalise(array $fields, array $input): array
    {
        $out = [];
        foreach ($fields as $field) {
            $out[$field['key']] = $this->cast($field, $input[$field['key']] ?? null);
        }

        return $out;
    }

    /** @param  array<string, mixed>  $field */
    protected function cast(array $field, mixed $value): mixed
    {
        if ($value === null || $value === '') {
            return match ($field['type']) {
                'toggle' => $value === null ? (bool) ($field['default'] ?? false) : false,
                'repeater', 'checkboxes' => [],
                default => $field['default'] ?? null,
            };
        }

        return match ($field['type']) {
            'money', 'number', 'percent' => (float) $value,
            'integer' => (int) $value,
            'toggle' => filter_var($value, FILTER_VALIDATE_BOOL),
            'checkboxes' => array_values(array_map('strval', (array) $value)),
            'repeater' => array_values(array_map(fn ($item) => collect($field['fields'] ?? [])->mapWithKeys(fn ($sub) => [$sub['key'] => $this->cast($sub, is_array($item) ? ($item[$sub['key']] ?? null) : null)])->all(), is_array($value) ? $value : [])),
            default => is_scalar($value) ? (string) $value : null,
        };
    }

    /**
     * The inputs as label → value lines for the report. Fields marked `personal` (names, matter
     * details) are masked unless the user chose to include them.
     *
     * @param  array<string, mixed>  $input
     * @return list<array{label: string, value: string, items?: list<list<array{label: string, value: string}>>}>
     */
    public function inputSummary(array $input, bool $showPersonal = false): array
    {
        $lines = [];
        foreach ($this->visibleFields($this->fields(), $input) as $field) {
            $value = $input[$field['key']] ?? null;
            if ($field['type'] === 'repeater') {
                if (! $value) {
                    continue;
                }
                $items = [];
                foreach ($value as $i => $item) {
                    $items[] = array_values(array_filter(array_map(fn ($sub) => ($item[$sub['key']] ?? null) === null || ($item[$sub['key']] ?? null) === '' ? null : ['label' => $sub['label'], 'value' => ($sub['personal'] ?? false) && ! $showPersonal ? __(':label :n', ['label' => $field['item_label'] ?? __('Item'), 'n' => $i + 1]) : $this->display($sub, $item[$sub['key']])], $field['fields'] ?? [])));
                }
                $lines[] = ['label' => $field['label'], 'value' => (string) count($value), 'items' => $items];

                continue;
            }
            if ($value === null || $value === '' || $value === [] || ($field['type'] === 'toggle' && ! $value && ! ($field['always_show'] ?? false))) {
                continue;
            }
            $lines[] = ['label' => $field['label'], 'value' => ($field['personal'] ?? false) && ! $showPersonal ? __('(withheld)') : $this->display($field, $value)];
        }

        return $lines;
    }

    /** @param  array<string, mixed>  $field */
    protected function display(array $field, mixed $value): string
    {
        return match ($field['type']) {
            'money' => Money::format((float) $value),
            'percent' => rtrim(rtrim(number_format((float) $value, 4, '.', ''), '0'), '.').'%',
            'number' => rtrim(rtrim(number_format((float) $value, 4, '.', ','), '0'), '.').(isset($field['suffix']) ? ' '.$field['suffix'] : ''),
            'toggle' => $value ? __('Yes') : __('No'),
            'select', 'segmented' => collect($field['options'] ?? [])->firstWhere('value', $value)['label'] ?? (string) $value,
            'checkboxes' => collect($field['options'] ?? [])->whereIn('value', (array) $value)->pluck('label')->implode(', '),
            default => (string) $value,
        };
    }

    protected function result(): ResultBuilder
    {
        return (new ResultBuilder)->disclaimer($this->disclaimer());
    }

    /**
     * Field helper.
     *
     * @param  array<string, mixed>  $extra
     * @return array<string, mixed>
     */
    protected function field(string $type, string $key, string $label, array $extra = []): array
    {
        return ['key' => $key, 'type' => $type, 'label' => $label] + $extra;
    }

    /**
     * @param  array<string, string>  $options  value => label
     * @return list<array{value: string, label: string}>
     */
    protected function options(array $options): array
    {
        return array_map(fn ($value, $label) => ['value' => (string) $value, 'label' => $label], array_keys($options), $options);
    }
}
