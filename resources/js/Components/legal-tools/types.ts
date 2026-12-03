/** Shapes produced by App\Services\LegalTools (tool schema and ResultBuilder). */
export type FieldOption = { value: string | number; label: string; meta?: Record<string, unknown> };

export type VisibleIf = { field: string; equals?: string | number | boolean; in?: (string | number)[]; truthy?: boolean; falsy?: boolean } | null;

export type ToolField = {
    key: string;
    type: 'money' | 'number' | 'integer' | 'percent' | 'text' | 'textarea' | 'select' | 'segmented' | 'toggle' | 'date' | 'checkboxes' | 'repeater';
    label: string;
    hint?: string;
    required?: boolean;
    min?: number;
    max?: number;
    step?: number;
    default?: unknown;
    options?: FieldOption[];
    filter_by?: Record<string, string>;
    visible_if?: VisibleIf;
    section?: string;
    width?: 'half' | 'full';
    suffix?: string;
    personal?: boolean;
    placeholder?: string;
    fields?: ToolField[];
    add_label?: string;
    item_label?: string;
    min_items?: number;
    max_items?: number;
};

export type ToolSummary = { key: string; name: string; description: string; category: string; icon: string; guide: string | null };

export type ToolSchema = ToolSummary & { fields: ToolField[]; defaults: Record<string, unknown>; about: string[]; disclaimer: string };

export type Format = 'money' | 'percent' | 'fraction' | 'number' | 'area' | 'date' | 'days' | 'text';

export type ResultRule = {
    id: number; code: string; name: string; jurisdiction: string; jurisdiction_label: string; provision: string | null; schedule: string | null;
    source: string | null; source_url: string | null; effective_from: string | null; effective_to: string | null; notes: string | null; reviewed_at: string | null; outdated: boolean;
};

export type ToolResult = {
    status: 'ok' | 'manual_review' | 'no_rule';
    headline: { label: string; value: unknown; format: Format; caption: string | null } | null;
    summary: { label: string; value: unknown; format: Format; tone: string | null }[];
    tables: { title: string; columns: { key: string; label: string; format?: Format; align?: 'start' | 'end' }[]; rows: Record<string, unknown>[]; footer: Record<string, unknown> | null }[];
    chart: { title: string; type: 'donut' | 'bars'; format: Format; items: { label: string; value: number }[] } | null;
    steps: { label: string; detail: string }[];
    explanations: { title: string; body: string; tone: string | null }[];
    warnings: { tone: 'info' | 'warning' | 'danger'; text: string }[];
    notes: string[];
    references: { label: string; detail: string; url: string | null }[];
    rules: ResultRule[];
    disclaimer: string;
};

export type InputLine = { label: string; value: string; items?: { label: string; value: string }[][] };

export type Inputs = Record<string, unknown>;
