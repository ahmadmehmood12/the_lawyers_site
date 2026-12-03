import { Feather } from '@expo/vector-icons';
import { useState } from 'react';
import { Linking, Pressable, View } from 'react-native';

import { Alert, Badge, Button, Card, Chip, DateField, Input, Picker, SwitchRow, Txt } from '@/components';
import { blankItem, filteredOptions, formatValue, isVisible, statusLabel, type InputLine, type Inputs, type ToolField, type ToolResult } from '@/lib/legalTools';
import { useTheme } from '@/theme';

type Errors = Record<string, string>;

/**
 * The calculator form built from the server's field schema (same schema as the web page and the
 * PDF). Hidden fields (`visible_if`) are not shown and the server drops them before validating.
 * Validation errors come back keyed `inputs.<key>` / `inputs.<key>.<i>.<sub>`.
 */
export function ToolForm({ fields, values, onChange, errors }: { fields: ToolField[]; values: Inputs; onChange: (values: Inputs) => void; errors: Errors }) {
  const { spacing } = useTheme();
  const visible = fields.filter((f) => isVisible(f.visible_if, values));
  const sections: { title: string | null; fields: ToolField[] }[] = [];
  visible.forEach((f) => {
    const title = f.section ?? null;
    const last = sections[sections.length - 1];
    if (last && last.title === title) {
      last.fields.push(f);
    } else {
      sections.push({ title, fields: [f] });
    }
  });
  const set = (key: string, value: unknown) => onChange({ ...values, [key]: value });

  return (
    <View style={{ gap: spacing.xl }}>
      {sections.map((s, i) => (
        <View key={`${s.title}-${i}`} style={{ gap: spacing.lg }}>
          {s.title ? <Txt variant="label" tone="accent" style={{ textTransform: 'uppercase', letterSpacing: 0.6 }}>{s.title}</Txt> : null}
          {s.fields.map((f) => (
            <Field key={f.key} field={f} value={values[f.key]} values={values} onChange={(v) => set(f.key, v)} error={errors[`inputs.${f.key}`]} errors={errors} errorPrefix={`inputs.${f.key}`} />
          ))}
        </View>
      ))}
    </View>
  );
}

function Field({ field, value, values, onChange, error, errors, errorPrefix }: { field: ToolField; value: unknown; values: Inputs; onChange: (v: unknown) => void; error?: string; errors: Errors; errorPrefix: string }) {
  const { c, spacing, radius } = useTheme();
  const label = `${field.label}${field.required ? ' *' : ''}`;
  const hint = field.hint;
  const str = value === null || value === undefined ? '' : String(value);

  switch (field.type) {
    case 'money':
    case 'number':
    case 'percent':
      return (
        <Input
          label={`${label}${field.type === 'money' ? ' (Rs)' : field.type === 'percent' ? ' (%)' : field.suffix ? ` (${field.suffix})` : ''}`}
          value={str}
          onChangeText={(t) => onChange(t.replace(/[^0-9.]/g, ''))}
          keyboardType="decimal-pad"
          placeholder={field.placeholder}
          hint={hint}
          error={error}
        />
      );
    case 'integer':
      if ((field.max ?? 1000) <= 60) {
        return <Counter label={label} value={Number(value ?? 0) || 0} min={field.min ?? 0} max={field.max ?? 60} onChange={onChange} hint={hint} error={error} />;
      }
      return <Input label={label} value={str} onChangeText={(t) => onChange(t.replace(/[^0-9]/g, ''))} keyboardType="number-pad" hint={hint} error={error} />;
    case 'text':
      return <Input label={label} value={str} onChangeText={onChange} placeholder={field.placeholder} hint={hint} error={error} maxLength={field.max ?? 255} />;
    case 'textarea':
      return <Input label={label} value={str} onChangeText={onChange} placeholder={field.placeholder} hint={hint} error={error} multiline numberOfLines={4} style={{ minHeight: 96, textAlignVertical: 'top' }} />;
    case 'date':
      return (
        <View style={{ gap: 4 }}>
          <DateField label={field.label} required={field.required} value={str} onChange={onChange} error={error} />
          {hint ? <Txt variant="caption" tone="muted">{hint}</Txt> : null}
        </View>
      );
    case 'select': {
      const options = filteredOptions(field, values).map((o) => ({ value: String(o.value), label: o.label }));
      return (
        <View style={{ gap: 4 }}>
          <Picker label={field.label} required={field.required} value={str} options={options} onChange={(v) => onChange(v === null ? null : String(v))} error={error} />
          {hint ? <Txt variant="caption" tone="muted">{hint}</Txt> : null}
        </View>
      );
    }
    case 'segmented':
    case 'checkboxes': {
      const multiple = field.type === 'checkboxes';
      const selected = multiple ? (Array.isArray(value) ? value.map(String) : []) : [str];
      return (
        <View style={{ gap: 6 }}>
          <Txt variant="label">{label}</Txt>
          <View style={{ flexDirection: 'row', flexWrap: 'wrap', gap: spacing.sm }}>
            {(field.options ?? []).map((o) => {
              const v = String(o.value);
              const on = selected.includes(v);
              return <Chip key={v} label={o.label} selected={on} onPress={() => onChange(multiple ? (on ? selected.filter((x) => x !== v) : [...selected, v]) : v)} />;
            })}
          </View>
          {hint ? <Txt variant="caption" tone="muted">{hint}</Txt> : null}
          {error ? <Txt variant="caption" tone="danger">{error}</Txt> : null}
        </View>
      );
    }
    case 'toggle':
      return <SwitchRow label={field.label} hint={hint} value={value === true || value === 1 || value === '1'} onChange={onChange} />;
    case 'repeater': {
      const items = Array.isArray(value) ? (value as Inputs[]) : [];
      const max = field.max_items ?? 30;
      const update = (i: number, next: Inputs) => onChange(items.map((it, j) => (j === i ? next : it)));
      return (
        <View style={{ gap: spacing.md }}>
          <Txt variant="label">{label}</Txt>
          {hint ? <Txt variant="caption" tone="muted">{hint}</Txt> : null}
          {items.map((item, i) => (
            <View key={i} style={{ gap: spacing.md, padding: spacing.md, borderRadius: radius.md, borderWidth: 1, borderColor: c.border, backgroundColor: c.surfaceAlt }}>
              <View style={{ flexDirection: 'row', alignItems: 'center', justifyContent: 'space-between' }}>
                <Txt variant="label" tone="muted">{`${field.item_label ?? 'Item'} ${i + 1}`}</Txt>
                <Pressable hitSlop={10} onPress={() => onChange(items.filter((_, j) => j !== i))}><Feather name="trash-2" size={16} color={c.danger} /></Pressable>
              </View>
              {(field.fields ?? []).map((sub) => (
                <Field key={sub.key} field={sub} value={item[sub.key]} values={item} onChange={(v) => update(i, { ...item, [sub.key]: v })} error={errors[`${errorPrefix}.${i}.${sub.key}`]} errors={errors} errorPrefix={`${errorPrefix}.${i}.${sub.key}`} />
              ))}
            </View>
          ))}
          {items.length < max ? <Button title={field.add_label ?? 'Add'} icon="plus" variant="secondary" size="sm" onPress={() => onChange([...items, blankItem(field)])} /> : null}
          {error ? <Txt variant="caption" tone="danger">{error}</Txt> : null}
        </View>
      );
    }
    default:
      return null;
  }
}

function Counter({ label, value, min, max, onChange, hint, error }: { label: string; value: number; min: number; max: number; onChange: (v: number) => void; hint?: string; error?: string }) {
  const { c, radius } = useTheme();
  const btn = (icon: 'minus' | 'plus', disabled: boolean, next: number) => (
    <Pressable disabled={disabled} onPress={() => onChange(next)} hitSlop={6} style={{ width: 38, height: 38, borderRadius: radius.md, borderWidth: 1, borderColor: c.border, alignItems: 'center', justifyContent: 'center', backgroundColor: c.surface, opacity: disabled ? 0.4 : 1 }}>
      <Feather name={icon} size={16} color={c.text} />
    </Pressable>
  );
  return (
    <View style={{ gap: 4 }}>
      <View style={{ flexDirection: 'row', alignItems: 'center', gap: 12 }}>
        <Txt variant="label" style={{ flex: 1 }}>{label}</Txt>
        {btn('minus', value <= min, Math.max(min, value - 1))}
        <Txt variant="subtitle" style={{ minWidth: 28, textAlign: 'center' }}>{value}</Txt>
        {btn('plus', value >= max, Math.min(max, value + 1))}
      </View>
      {hint ? <Txt variant="caption" tone="muted">{hint}</Txt> : null}
      {error ? <Txt variant="caption" tone="danger">{error}</Txt> : null}
    </View>
  );
}

/** "About the law" notes and the disclaimer shown with every tool. */
export function AboutTool({ about }: { about: string[] }) {
  const { spacing } = useTheme();
  if (!about.length) {
    return null;
  }
  return (
    <Card>
      <Txt variant="label" style={{ marginBottom: spacing.sm }}>What the law says</Txt>
      <View style={{ gap: spacing.sm }}>
        {about.map((a, i) => <Txt key={i} variant="caption" tone="muted">• {a}</Txt>)}
      </View>
    </Card>
  );
}

/** The calculation result (ResultBuilder::toArray), rendered like the web result panel and the PDF. */
export function ToolResultView({ result, inputs }: { result: ToolResult; inputs?: InputLine[] }) {
  const { c, spacing, radius } = useTheme();
  const toneOf = (tone: string | null) => (tone === 'success' ? 'success' : tone === 'danger' ? 'danger' : tone === 'warning' ? 'warning' : 'default') as 'success' | 'danger' | 'warning' | 'default';

  return (
    <View style={{ gap: spacing.lg }}>
      {result.status !== 'ok' ? (
        <Alert tone={result.status === 'no_rule' ? 'danger' : 'warning'} title={statusLabel(result.status)} message={result.status === 'no_rule' ? 'No published rule covers part of this calculation. Do not rely on a figure until it is verified from the current law and notifications.' : 'This case has features the calculator cannot settle on its own. Read the warnings below.'} />
      ) : null}

      {result.headline ? (
        <Card tone="primary">
          <Txt variant="caption" style={{ color: '#ffffffcc' }}>{result.headline.label}</Txt>
          <Txt variant="title" style={{ color: '#ffffff', marginTop: 2 }}>{formatValue(result.headline.value, result.headline.format)}</Txt>
          {result.headline.caption ? <Txt variant="caption" style={{ color: '#ffffffcc', marginTop: 4 }}>{result.headline.caption}</Txt> : null}
        </Card>
      ) : null}

      {result.summary.length ? (
        <Card>
          {result.summary.map((s, i) => (
            <View key={i} style={{ flexDirection: 'row', justifyContent: 'space-between', gap: spacing.md, paddingVertical: spacing.sm, borderBottomWidth: i === result.summary.length - 1 ? 0 : 1, borderBottomColor: c.border }}>
              <Txt variant="caption" tone="muted" style={{ flex: 1 }}>{s.label}</Txt>
              <Txt variant="label" tone={toneOf(s.tone)}>{formatValue(s.value, s.format)}</Txt>
            </View>
          ))}
        </Card>
      ) : null}

      {result.warnings.map((w, i) => <Alert key={i} tone={w.tone === 'danger' ? 'danger' : w.tone === 'warning' ? 'warning' : 'info'} message={w.text} />)}

      {result.chart && result.chart.items.length ? <Bars chart={result.chart} /> : null}

      {result.tables.map((t, i) => (
        <View key={i} style={{ gap: spacing.sm }}>
          <Txt variant="subtitle">{t.title}</Txt>
          {t.rows.map((row, j) => <TableRow key={j} columns={t.columns} row={row} />)}
          {t.footer ? <TableRow columns={t.columns} row={t.footer} footer /> : null}
        </View>
      ))}

      {inputs && inputs.length ? (
        <Card>
          <Txt variant="label" style={{ marginBottom: spacing.sm }}>Inputs</Txt>
          {inputs.map((line, i) => (
            <View key={i} style={{ paddingVertical: 6 }}>
              <View style={{ flexDirection: 'row', justifyContent: 'space-between', gap: spacing.md }}>
                <Txt variant="caption" tone="muted" style={{ flex: 1 }}>{line.label}</Txt>
                <Txt variant="caption" weight="600">{line.value}</Txt>
              </View>
              {line.items?.map((item, k) => (
                <Txt key={k} variant="caption" tone="faint" style={{ marginTop: 2 }}>{`${k + 1}. ${item.map((x) => `${x.label}: ${x.value}`).join(' · ')}`}</Txt>
              ))}
            </View>
          ))}
        </Card>
      ) : null}

      {result.explanations.length ? (
        <View style={{ gap: spacing.sm }}>
          <Txt variant="subtitle">Explanations</Txt>
          {result.explanations.map((e, i) => <Expandable key={i} title={e.title} body={e.body} />)}
        </View>
      ) : null}

      {result.steps.length ? (
        <Card>
          <Txt variant="label" style={{ marginBottom: spacing.sm }}>How it was worked out</Txt>
          {result.steps.map((s, i) => (
            <View key={i} style={{ flexDirection: 'row', gap: spacing.sm, paddingVertical: 4 }}>
              <View style={{ width: 22, height: 22, borderRadius: 11, backgroundColor: c.primarySoft, alignItems: 'center', justifyContent: 'center' }}><Txt variant="caption" tone="primary">{i + 1}</Txt></View>
              <View style={{ flex: 1 }}>
                <Txt variant="caption" weight="600">{s.label}</Txt>
                <Txt variant="caption" tone="muted">{s.detail}</Txt>
              </View>
            </View>
          ))}
        </Card>
      ) : null}

      {result.notes.length ? (
        <View style={{ gap: 4 }}>
          {result.notes.map((n, i) => <Txt key={i} variant="caption" tone="muted">• {n}</Txt>)}
        </View>
      ) : null}

      {result.rules.length ? (
        <Card>
          <Txt variant="label" style={{ marginBottom: spacing.sm }}>Rules applied</Txt>
          {result.rules.map((r) => (
            <View key={r.id} style={{ paddingVertical: 6, gap: 2 }}>
              <View style={{ flexDirection: 'row', alignItems: 'center', gap: spacing.sm }}>
                <Txt variant="caption" weight="600" style={{ flex: 1 }}>{r.name}</Txt>
                {r.outdated ? <Badge label="Review due" tone="warning" /> : null}
              </View>
              <Txt variant="caption" tone="muted">{[r.jurisdiction_label, r.provision, r.schedule, r.effective_from ? `In force from ${formatValue(r.effective_from, 'date')}` : null].filter(Boolean).join(' · ')}</Txt>
              {r.source_url ? <Pressable onPress={() => void Linking.openURL(r.source_url as string)}><Txt variant="caption" tone="accent">Official source</Txt></Pressable> : null}
            </View>
          ))}
        </Card>
      ) : null}

      {result.references.length ? (
        <Card>
          <Txt variant="label" style={{ marginBottom: spacing.sm }}>Legal references</Txt>
          {result.references.map((r, i) => (
            <View key={i} style={{ paddingVertical: 4 }}>
              <Txt variant="caption" weight="600">{r.label}</Txt>
              {r.detail ? <Txt variant="caption" tone="muted">{r.detail}</Txt> : null}
            </View>
          ))}
        </Card>
      ) : null}

      <View style={{ padding: spacing.md, borderRadius: radius.md, backgroundColor: c.surfaceAlt, borderWidth: 1, borderColor: c.border }}>
        <Txt variant="caption" tone="faint">{result.disclaimer}</Txt>
      </View>
    </View>
  );
}

function TableRow({ columns, row, footer }: { columns: ToolResult['tables'][number]['columns']; row: Record<string, unknown>; footer?: boolean }) {
  const { c, spacing, radius } = useTheme();
  const [first, ...rest] = columns;
  const cells = rest.filter((col) => row[col.key] !== null && row[col.key] !== undefined && row[col.key] !== '');
  return (
    <View style={{ padding: spacing.md, borderRadius: radius.md, borderWidth: 1, borderColor: footer ? c.primary : c.border, backgroundColor: footer ? c.primarySoft : c.surface, gap: 4 }}>
      {first ? <Txt variant="label">{formatValue(row[first.key], first.format)}</Txt> : null}
      {cells.map((col) => (
        <View key={col.key} style={{ flexDirection: 'row', justifyContent: 'space-between', gap: spacing.md }}>
          <Txt variant="caption" tone="muted">{col.label}</Txt>
          <Txt variant="caption" weight={col.format === 'money' || footer ? '700' : '500'} style={{ flexShrink: 1, textAlign: 'right' }}>{formatValue(row[col.key], col.format)}</Txt>
        </View>
      ))}
    </View>
  );
}

function Bars({ chart }: { chart: NonNullable<ToolResult['chart']> }) {
  const { c, spacing } = useTheme();
  const total = chart.items.reduce((sum, i) => sum + Math.max(0, i.value), 0);
  const max = Math.max(...chart.items.map((i) => i.value), 0);
  return (
    <Card>
      <Txt variant="label" style={{ marginBottom: spacing.sm }}>{chart.title}</Txt>
      <View style={{ gap: spacing.sm }}>
        {chart.items.map((item, i) => {
          const share = chart.type === 'donut' ? (total > 0 ? item.value / total : 0) : max > 0 ? item.value / max : 0;
          return (
            <View key={i} style={{ gap: 4 }}>
              <View style={{ flexDirection: 'row', justifyContent: 'space-between', gap: spacing.sm }}>
                <Txt variant="caption" style={{ flex: 1 }} numberOfLines={1}>{item.label}</Txt>
                <Txt variant="caption" weight="600">{formatValue(item.value, chart.format)}{chart.type === 'donut' && total > 0 ? ` · ${(share * 100).toFixed(1)}%` : ''}</Txt>
              </View>
              <View style={{ height: 8, borderRadius: 4, backgroundColor: c.surfaceAlt, overflow: 'hidden' }}>
                <View style={{ width: `${Math.max(2, share * 100)}%`, height: '100%', borderRadius: 4, backgroundColor: c.primary }} />
              </View>
            </View>
          );
        })}
      </View>
    </Card>
  );
}

function Expandable({ title, body }: { title: string; body: string }) {
  const { c, spacing, radius } = useTheme();
  const [open, setOpen] = useState(false);
  return (
    <Pressable onPress={() => setOpen((o) => !o)} style={{ padding: spacing.md, borderRadius: radius.md, borderWidth: 1, borderColor: c.border, backgroundColor: c.surface, gap: 6 }}>
      <View style={{ flexDirection: 'row', alignItems: 'center', gap: spacing.sm }}>
        <Txt variant="label" style={{ flex: 1 }}>{title}</Txt>
        <Feather name={open ? 'chevron-up' : 'chevron-down'} size={16} color={c.textFaint} />
      </View>
      {open ? <Txt variant="caption" tone="muted">{body}</Txt> : null}
    </Pressable>
  );
}
