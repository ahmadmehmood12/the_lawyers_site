import { Minus, Plus, Trash2 } from 'lucide-react';
import { Fragment } from 'react';
import { Button, Checkbox, Input, Select, Textarea } from '@/Components/ui';
import { cn } from '@/lib/cn';
import { useT } from '@/lib/i18n';
import { filteredOptions, isVisible } from './format';
import type { Inputs, ToolField } from './types';

type Errors = Record<string, string>;

/**
 * Renders a Legal Tools form from the tool's field schema (LegalTool::fields). The server validates
 * the same schema, so this component only collects values; errors come back as `inputs.<key>`.
 */
export function ToolForm({ fields, values, onChange, errors = {}, prefix = 'inputs.' }: { fields: ToolField[]; values: Inputs; onChange: (values: Inputs) => void; errors?: Errors; prefix?: string }) {
    const set = (key: string, value: unknown) => onChange({ ...values, [key]: value });
    const visible = fields.filter((f) => isVisible(f.visible_if, values));
    const sections: { name: string; fields: ToolField[] }[] = [];
    visible.forEach((field) => {
        const name = field.section ?? '';
        const last = sections[sections.length - 1];
        if (last && last.name === name) last.fields.push(field);
        else sections.push({ name, fields: [field] });
    });

    return (
        <div className="space-y-6">
            {sections.map((section, i) => (
                <fieldset key={`${section.name}-${i}`} className="space-y-4">
                    {section.name && <legend className="mb-1 text-xs font-semibold uppercase tracking-wide text-gold-700 dark:text-gold-400">{section.name}</legend>}
                    <div className="grid gap-4 sm:grid-cols-2">
                        {section.fields.map((field) => (
                            <div key={field.key} className={cn(field.width === 'half' && field.type !== 'repeater' && field.type !== 'checkboxes' ? 'sm:col-span-1' : 'sm:col-span-2')}>
                                <FieldControl field={field} value={values[field.key]} values={values} onChange={(v) => set(field.key, v)} error={errors[prefix + field.key]} errors={errors} errorKey={prefix + field.key} />
                            </div>
                        ))}
                    </div>
                </fieldset>
            ))}
        </div>
    );
}

function FieldControl({ field, value, values, onChange, error, errors, errorKey }: { field: ToolField; value: unknown; values: Inputs; onChange: (value: unknown) => void; error?: string; errors: Errors; errorKey: string }) {
    const t = useT();
    const common = { label: field.label, hint: field.hint, error, required: field.required };

    switch (field.type) {
        case 'money':
        case 'number':
        case 'integer':
        case 'percent':
            return field.type === 'integer' && (field.max ?? 1000) <= 60 ? (
                <Counter field={field} value={value} onChange={onChange} error={error} />
            ) : (
                <Input {...common} type="number" inputMode={field.type === 'integer' ? 'numeric' : 'decimal'} min={field.min} max={field.max}
                    step={field.step ?? (field.type === 'integer' ? 1 : field.type === 'money' ? 1 : 'any')} placeholder={field.placeholder ?? (field.type === 'money' ? 'Rs' : undefined)}
                    value={value === null || value === undefined ? '' : String(value)} onChange={(e) => onChange(e.target.value === '' ? null : e.target.value)}
                    className={field.suffix || field.type === 'percent' ? 'pe-14' : undefined} />
            );
        case 'text':
            return <Input {...common} value={String(value ?? '')} maxLength={field.max} placeholder={field.placeholder} onChange={(e) => onChange(e.target.value)} />;
        case 'textarea':
            return <Textarea {...common} value={String(value ?? '')} maxLength={field.max} rows={3} placeholder={field.placeholder} onChange={(e) => onChange(e.target.value)} />;
        case 'select': {
            const options = filteredOptions(field, values).map((o) => ({ value: String(o.value), label: o.label }));
            return <Select {...common} options={options} value={value === null || value === undefined ? '' : String(value)} placeholder={field.required ? undefined : (field.placeholder ?? t('Choose…'))} onChange={(e) => onChange(e.target.value === '' ? null : e.target.value)} />;
        }
        case 'segmented':
            return (
                <div className="space-y-1.5">
                    <p className="text-sm font-medium text-navy-800 dark:text-navy-200">{field.label}</p>
                    <div role="radiogroup" aria-label={field.label} className="inline-flex flex-wrap gap-1 rounded-lg bg-navy-50 p-1 dark:bg-navy-800">
                        {(field.options ?? []).map((o) => {
                            const active = String(value ?? '') === String(o.value);
                            return (
                                <button key={o.value} type="button" role="radio" aria-checked={active} onClick={() => onChange(String(o.value))}
                                    className={cn('rounded-md px-3 py-1.5 text-sm font-medium transition', active ? 'bg-white text-navy-900 shadow-sm dark:bg-navy-950 dark:text-white' : 'text-navy-600 hover:text-navy-900 dark:text-navy-300')}>
                                    {o.label}
                                </button>
                            );
                        })}
                    </div>
                    {field.hint && <p className="text-xs text-navy-500">{field.hint}</p>}
                    {error && <p className="text-xs font-medium text-red-600">{error}</p>}
                </div>
            );
        case 'toggle':
            return (
                <div className="rounded-lg border border-navy-100 px-3 py-2.5 dark:border-navy-800">
                    <Checkbox label={field.label} checked={!!value && value !== '0'} onChange={(e) => onChange(e.target.checked)} error={error} />
                    {field.hint && <p className="ms-6.5 mt-1 text-xs text-navy-500">{field.hint}</p>}
                </div>
            );
        case 'date':
            return <Input {...common} type="date" value={String(value ?? '')} onChange={(e) => onChange(e.target.value || null)} />;
        case 'checkboxes': {
            const selected = Array.isArray(value) ? value.map(String) : [];
            return (
                <div className="space-y-2">
                    <p className="text-sm font-medium text-navy-800 dark:text-navy-200">{field.label}</p>
                    {field.hint && <p className="text-xs text-navy-500">{field.hint}</p>}
                    <div className="grid gap-2 sm:grid-cols-2">
                        {(field.options ?? []).map((o) => (
                            <Checkbox key={o.value} label={o.label} checked={selected.includes(String(o.value))}
                                onChange={(e) => onChange(e.target.checked ? [...selected, String(o.value)] : selected.filter((s) => s !== String(o.value)))} />
                        ))}
                    </div>
                    {error && <p className="text-xs font-medium text-red-600">{error}</p>}
                </div>
            );
        }
        case 'repeater':
            return <Repeater field={field} value={value} onChange={onChange} error={error} errors={errors} errorKey={errorKey} />;
        default:
            return null;
    }
}

/** Compact stepper for counts of heirs and similar small integers. */
function Counter({ field, value, onChange, error }: { field: ToolField; value: unknown; onChange: (v: unknown) => void; error?: string }) {
    const n = Number(value ?? 0) || 0;
    const min = field.min ?? 0;
    const max = field.max ?? 99;
    return (
        <div className="space-y-1">
            <div className={cn('flex items-center justify-between gap-3 rounded-lg border px-3 py-2', error ? 'border-red-400' : 'border-navy-100 dark:border-navy-800')}>
                <span className="text-sm text-navy-800 dark:text-navy-200">{field.label}</span>
                <span className="flex items-center gap-1">
                    <button type="button" aria-label={`− ${field.label}`} disabled={n <= min} onClick={() => onChange(Math.max(min, n - 1))} className="grid size-7 place-items-center rounded-md ring-1 ring-navy-200 disabled:opacity-40 dark:ring-navy-700"><Minus className="size-3.5" /></button>
                    <input aria-label={field.label} inputMode="numeric" value={n} onChange={(e) => onChange(Math.min(max, Math.max(min, Number(e.target.value.replace(/\D/g, '')) || 0)))} className="w-10 border-0 bg-transparent p-0 text-center text-sm font-semibold tabular-nums focus:ring-0" />
                    <button type="button" aria-label={`+ ${field.label}`} disabled={n >= max} onClick={() => onChange(Math.min(max, n + 1))} className="grid size-7 place-items-center rounded-md ring-1 ring-navy-200 disabled:opacity-40 dark:ring-navy-700"><Plus className="size-3.5" /></button>
                </span>
            </div>
            {field.hint && <p className="text-xs text-navy-500">{field.hint}</p>}
            {error && <p className="text-xs font-medium text-red-600">{error}</p>}
        </div>
    );
}

function Repeater({ field, value, onChange, error, errors, errorKey }: { field: ToolField; value: unknown; onChange: (v: unknown) => void; error?: string; errors: Errors; errorKey: string }) {
    const t = useT();
    const items = Array.isArray(value) ? (value as Inputs[]) : [];
    const blank = () => Object.fromEntries((field.fields ?? []).map((s) => [s.key, s.default ?? (s.type === 'integer' ? 0 : null)]));
    const max = field.max_items ?? 30;

    return (
        <div className="space-y-2">
            <div className="flex items-center justify-between gap-3">
                <p className="text-sm font-medium text-navy-800 dark:text-navy-200">{field.label}{field.required && <span className="ms-0.5 text-red-600">*</span>}</p>
                <Button size="sm" variant="secondary" icon={<Plus className="size-3.5" />} disabled={items.length >= max} onClick={() => onChange([...items, blank()])}>{field.add_label ?? t('Add')}</Button>
            </div>
            {field.hint && <p className="text-xs text-navy-500">{field.hint}</p>}
            {items.length === 0 && <p className="rounded-lg border border-dashed border-navy-200 px-3 py-3 text-center text-xs text-navy-500 dark:border-navy-700">{t('None added.')}</p>}
            {items.map((item, i) => (
                <Fragment key={i}>
                    <div className="rounded-lg border border-navy-100 p-3 dark:border-navy-800">
                        <div className="mb-2 flex items-center justify-between">
                            <span className="text-xs font-semibold text-navy-500">{field.item_label ?? t('Item')} {i + 1}</span>
                            <button type="button" onClick={() => onChange(items.filter((_, j) => j !== i))} className="inline-flex items-center gap-1 text-xs text-red-600 hover:underline"><Trash2 className="size-3.5" />{t('Remove')}</button>
                        </div>
                        <div className="grid gap-3 sm:grid-cols-[repeat(auto-fit,minmax(9rem,1fr))]">
                            {(field.fields ?? []).map((sub) => (
                                <FieldControl key={sub.key} field={{ ...sub, width: 'half' }} value={item[sub.key]} values={item}
                                    onChange={(v) => onChange(items.map((it, j) => (j === i ? { ...it, [sub.key]: v } : it)))}
                                    error={errors[`${errorKey}.${i}.${sub.key}`]} errors={errors} errorKey={`${errorKey}.${i}.${sub.key}`} />
                            ))}
                        </div>
                    </div>
                </Fragment>
            ))}
            {error && <p className="text-xs font-medium text-red-600">{error}</p>}
        </div>
    );
}
