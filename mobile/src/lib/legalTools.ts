import type { Feather } from '@expo/vector-icons';

import { formatDate } from './format';

/**
 * Legal Tools (web resources/js/Components/legal-tools): the tool schema and result shapes produced by
 * App\Services\LegalTools on the server. The app renders the same schema and result as the web page
 * and the PDF; every calculation runs on the server.
 */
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
export type CalculationHeadline = ToolResult['headline'];

export type SavedCalculationRow = { id: number; tool: string; tool_name: string; title: string; status: ToolResult['status']; headline: CalculationHeadline; updated_at: string };
export type SavedCalculation = SavedCalculationRow & { reference: string | null; inputs: Inputs; input_summary: InputLine[]; result: ToolResult; created_at: string };

export type TermRow = { slug: string; term: string; term_ur: string | null; category: string; category_label: string; summary: string; summary_ur: string | null };
export type SectionRow = { id: number; number: string; heading: string; heading_en: string; excerpt: string; act: { slug: string; title: string; short_title: string | null; year: number | null } | null };
export type GuideRow = { slug: string; category: string; title: string; summary: string; icon: string | null };
export type ActRow = { slug: string; title: string; title_en: string; short_title: string | null; year: number | null; jurisdiction: string; jurisdiction_label: string; category: string; category_label: string; description: string | null; sections_count?: number; source_url?: string | null; reviewed_at?: string | null; outdated?: boolean };

/** Base path of the web-bridge API for Legal Tools (routes/api/v1.php, names api.v1.web.legal-tools.*). */
export const LEGAL_TOOLS = '/workspace/legal-tools';

/** Feather icon for each calculator (the web uses lucide names from the server). */
const TOOL_ICONS: Record<string, keyof typeof Feather.glyphMap> = {
  'property-value': 'home',
  'land-converter': 'maximize-2',
  'property-distribution': 'pie-chart',
  'property-transfer': 'repeat',
  inheritance: 'git-branch',
  'maintenance-worksheet': 'dollar-sign',
  'custody-guide': 'heart',
  'court-fee': 'file-text',
  limitation: 'clock',
  'legal-interest': 'percent',
  'notice-deadline': 'bell',
  'damages-worksheet': 'trending-down',
};

const CATEGORY_ICONS: Record<string, keyof typeof Feather.glyphMap> = {
  property: 'map',
  inheritance: 'git-branch',
  family: 'users',
  court: 'briefcase',
  dictionary: 'book',
  reference: 'book-open',
};

export const toolIcon = (key: string): keyof typeof Feather.glyphMap => TOOL_ICONS[key] ?? 'activity';
export const categoryIcon = (key: string): keyof typeof Feather.glyphMap => CATEGORY_ICONS[key] ?? 'grid';

const number = (value: number, digits = 4) => value.toLocaleString('en-PK', { maximumFractionDigits: digits });

/** Formats one result value the way the web page and the PDF do (CalculationReport::format). */
export function formatValue(value: unknown, format: Format | undefined): string {
  if (value === null || value === undefined || value === '') {
    return '—';
  }
  switch (format) {
    case 'money':
      return `Rs ${number(Number(value), 2)}`;
    case 'percent':
      return `${number(Number(value))}%`;
    case 'number':
    case 'area':
      return number(Number(value));
    case 'days':
      return `${number(Number(value), 0)} ${Number(value) === 1 ? 'day' : 'days'}`;
    case 'date':
      return formatDate(String(value));
    default:
      return String(value);
  }
}

const truthy = (v: unknown) => v === true || v === 1 || v === '1' || v === 'true' || (typeof v === 'number' && v > 0) || (typeof v === 'string' && v !== '' && v !== '0' && v !== 'false');

/** Same rule as LegalTool::isVisible on the server (hidden fields are dropped before validation). */
export function isVisible(cond: VisibleIf | undefined, values: Inputs): boolean {
  if (!cond) {
    return true;
  }
  const value = values[cond.field];
  if (cond.equals !== undefined) {
    return String(value ?? '') === String(cond.equals);
  }
  if (cond.in) {
    return cond.in.map(String).includes(String(value ?? ''));
  }
  if (cond.falsy) {
    return !truthy(value);
  }
  return truthy(value);
}

/** Options of a select narrowed by `filter_by` (e.g. court-fee rules for the chosen province and court). */
export function filteredOptions(field: ToolField, values: Inputs): FieldOption[] {
  const options = field.options ?? [];
  if (!field.filter_by) {
    return options;
  }
  return options.filter((o) => Object.entries(field.filter_by ?? {}).every(([metaKey, fieldKey]) => {
    const want = values[fieldKey];
    const have = o.meta?.[metaKey];
    if (metaKey === 'jurisdiction') {
      return have === want || have === 'federal';
    }
    return have === null || have === undefined || have === want;
  }));
}

/** Initial form values: the tool defaults, overlaid with saved inputs when editing a saved calculation. */
export function initialInputs(tool: ToolSchema, saved?: Inputs | null): Inputs {
  const values: Inputs = { ...tool.defaults, ...(saved ?? {}) };
  tool.fields.forEach((f) => {
    if (f.type === 'repeater' && !Array.isArray(values[f.key])) {
      values[f.key] = [];
    }
  });
  return values;
}

/** A blank repeater row with each sub-field's default. */
export function blankItem(field: ToolField): Inputs {
  return Object.fromEntries((field.fields ?? []).map((sub) => [sub.key, sub.default ?? (sub.type === 'toggle' ? false : null)]));
}

export const statusLabel = (status: ToolResult['status']): string => (status === 'ok' ? 'Calculated' : status === 'manual_review' ? 'Review by a lawyer required' : 'Manual verification required');
