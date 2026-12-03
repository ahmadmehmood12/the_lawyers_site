import { Feather } from '@expo/vector-icons';
import { useMemo, useState, type ReactNode } from 'react';
import { FlatList, KeyboardAvoidingView, Modal, Platform, Pressable, ScrollView, StyleSheet, Switch, View } from 'react-native';

import { errorMessage, fieldErrors } from '@/api';
import { useTheme } from '@/theme';
import { Alert } from './Alert';
import { Button } from './Button';
import { Input } from './Input';
import { Screen } from './Screen';
import { Txt } from './Txt';

export type PickOption = { value: string | number; label: string };

/** Bottom sheet shared by the pickers: dimmed backdrop, title row, Done / Close. `tall` gives long lists a fixed height to scroll in. */
function PickerSheet({ visible, title, onClose, closeLabel = 'Close', tall, children }: { visible: boolean; title: string; onClose: () => void; closeLabel?: string; tall?: boolean; children: ReactNode }) {
  const { c, spacing, radius } = useTheme();
  return (
    <Modal visible={visible} animationType="slide" transparent onRequestClose={onClose}>
      <KeyboardAvoidingView behavior={Platform.OS === 'ios' ? 'padding' : undefined} style={{ flex: 1, justifyContent: 'flex-end', backgroundColor: c.overlay }}>
        <Pressable style={{ flex: 1 }} onPress={onClose} />
        <View style={{ height: tall ? '80%' : undefined, maxHeight: '85%', backgroundColor: c.surface, borderTopLeftRadius: radius.xl, borderTopRightRadius: radius.xl, padding: spacing.lg, paddingBottom: spacing.xl, gap: spacing.md }}>
          <View style={{ flexDirection: 'row', justifyContent: 'space-between', alignItems: 'center' }}>
            <Txt variant="heading" style={{ flex: 1 }} numberOfLines={1}>{title}</Txt>
            <Pressable onPress={onClose} hitSlop={10}><Txt variant="label" tone="accent">{closeLabel}</Txt></Pressable>
          </View>
          {children}
        </View>
      </KeyboardAvoidingView>
    </Modal>
  );
}

/** The closed state of every picker: looks like an Input (label, hairline border, icon), opens its sheet on tap. */
function FieldButton({ label, text, placeholder, icon, error, hint, onPress }: { label: string; text: string; placeholder: string; icon: keyof typeof Feather.glyphMap; error?: string; hint?: string; onPress: () => void }) {
  const { c, spacing, radius } = useTheme();
  return (
    <View style={{ gap: spacing.xs }}>
      <Txt variant="label" tone="muted">{label}</Txt>
      <Pressable accessibilityRole="button" accessibilityLabel={`${label}: ${text || placeholder}`} onPress={onPress} style={{ flexDirection: 'row', alignItems: 'center', minHeight: 48, paddingHorizontal: spacing.md, borderRadius: radius.md, borderWidth: StyleSheet.hairlineWidth, borderColor: error ? c.danger : c.borderStrong, backgroundColor: c.surface }}>
        <Txt style={{ flex: 1 }} tone={text ? 'default' : 'faint'} numberOfLines={1}>{text || placeholder}</Txt>
        <Feather name={icon} size={18} color={c.textFaint} />
      </Pressable>
      {error ? <Txt variant="caption" tone="danger">{error}</Txt> : hint ? <Txt variant="caption" tone="faint">{hint}</Txt> : null}
    </View>
  );
}

/** Tappable field that opens a searchable list (single or multiple choice). */
export function Picker({ label, value, options, onChange, placeholder = 'Select', error, hint, multiple, required, emptyText = 'Nothing to choose from yet.' }: {
  label: string;
  value: string | number | (string | number)[] | null | undefined;
  options: PickOption[];
  onChange: (value: any) => void;
  placeholder?: string;
  error?: string;
  hint?: string;
  multiple?: boolean;
  required?: boolean;
  /** Shown in the sheet when there are no options (e.g. "Select a district first"). */
  emptyText?: string;
}) {
  const { c } = useTheme();
  const [open, setOpen] = useState(false);
  const [q, setQ] = useState('');
  const selected = (Array.isArray(value) ? value : value === null || value === undefined || value === '' ? [] : [value]).map(String);
  const text = options.filter((o) => selected.includes(String(o.value))).map((o) => o.label).join(', ');
  const list = useMemo(() => (q ? options.filter((o) => o.label.toLowerCase().includes(q.toLowerCase())) : options), [q, options]);
  const long = options.length > 6;
  const close = () => { setOpen(false); setQ(''); };

  const choose = (o: PickOption) => {
    if (multiple) {
      const next = selected.includes(String(o.value)) ? ((value as (string | number)[]) ?? []).filter((v) => String(v) !== String(o.value)) : [...((value as (string | number)[]) ?? []), o.value];
      onChange(next);
    } else {
      onChange(o.value);
      close();
    }
  };

  return (
    <View>
      <FieldButton label={`${label}${required ? ' *' : ''}`} text={text} placeholder={placeholder} icon="chevron-down" error={error} hint={hint} onPress={() => setOpen(true)} />
      <PickerSheet visible={open} title={label} onClose={close} closeLabel={multiple ? 'Done' : 'Close'} tall={long}>
        {long ? <Input icon="search" placeholder="Search" value={q} onChangeText={setQ} /> : null}
        {!required && !multiple && options.length ? (
          <Pressable onPress={() => { onChange(null); close(); }} style={{ paddingVertical: 12, borderBottomWidth: 1, borderBottomColor: c.border }}><Txt tone="muted">— None —</Txt></Pressable>
        ) : null}
        {/* A long list fills the fixed-height sheet and scrolls; a short one takes its own height
            (flex:1 in a sheet without a set height collapses the list to nothing). */}
        <FlatList
          style={long ? { flex: 1 } : { flexGrow: 0 }}
          data={list}
          keyExtractor={(o) => String(o.value)}
          initialNumToRender={40}
          maxToRenderPerBatch={60}
          windowSize={15}
          ListHeaderComponent={long ? <Txt variant="caption" tone="faint" style={{ paddingVertical: 4 }}>{list.length} option{list.length === 1 ? '' : 's'}</Txt> : undefined}
          ListEmptyComponent={<Txt tone="muted" style={{ paddingVertical: 12 }}>{q ? 'No matches.' : emptyText}</Txt>}
          keyboardShouldPersistTaps="handled"
          renderItem={({ item }) => {
            const on = selected.includes(String(item.value));
            return (
              <Pressable onPress={() => choose(item)} style={{ flexDirection: 'row', alignItems: 'center', paddingVertical: 13, borderBottomWidth: 1, borderBottomColor: c.border }}>
                <Txt style={{ flex: 1 }} weight={on ? '700' : '400'}>{item.label}</Txt>
                {on ? <Feather name="check" size={18} color={c.primary} /> : null}
              </Pressable>
            );
          }}
        />
      </PickerSheet>
    </View>
  );
}

const pad = (n: number) => String(n).padStart(2, '0');
const iso = (d: Date) => `${d.getFullYear()}-${pad(d.getMonth() + 1)}-${pad(d.getDate())}`;
/** Today's date on the phone (local, not UTC: in Pakistan UTC is still yesterday until 5 AM). */
export const todayIso = () => iso(new Date());
/** A YYYY-MM-DD date moved by `days` (for min / max bounds such as "after the hearing date"). */
export const addDaysIso = (value: string, days: number) => { const d = parseIso(value); if (!d) return ''; d.setDate(d.getDate() + days); return iso(d); };
const parseIso = (v?: string | null): Date | null => {
  const m = /^(\d{4})-(\d{2})-(\d{2})/.exec(v ?? '');
  return m ? new Date(Number(m[1]), Number(m[2]) - 1, Number(m[3])) : null;
};
const MONTHS = ['January', 'February', 'March', 'April', 'May', 'June', 'July', 'August', 'September', 'October', 'November', 'December'];
const WEEKDAYS = ['Mo', 'Tu', 'We', 'Th', 'Fr', 'Sa', 'Su'];

/** "Wed, 3 Dec 2026" for a YYYY-MM-DD value. */
export function formatDateValue(value?: string | null): string {
  const d = parseIso(value);
  return d ? `${d.toLocaleDateString('en-PK', { weekday: 'short' })}, ${d.getDate()} ${MONTHS[d.getMonth()].slice(0, 3)} ${d.getFullYear()}` : '';
}

/**
 * Date field (YYYY-MM-DD, the format the web forms send): opens a month calendar; tap the month to
 * jump to any year. `min` / `max` (YYYY-MM-DD) grey out days the server would reject.
 */
export function DateField({ label, value, onChange, error, hint, required, quick = true, min, max, placeholder = 'Select date' }: { label: string; value?: string | null; onChange: (v: string) => void; error?: string; hint?: string; required?: boolean; quick?: boolean; min?: string; max?: string; placeholder?: string }) {
  const { c, spacing, radius } = useTheme();
  const [open, setOpen] = useState(false);
  const [month, setMonth] = useState(() => new Date());
  const [years, setYears] = useState(false);
  const today = iso(new Date());
  const allowed = (day: string) => (!min || day >= min) && (!max || day <= max);

  const show = () => {
    const d = parseIso(value) ?? parseIso(max && today > max ? max : min && today < min ? min : today) ?? new Date();
    setMonth(new Date(d.getFullYear(), d.getMonth(), 1));
    setYears(false);
    setOpen(true);
  };
  const pick = (day: string) => { onChange(day); setOpen(false); };
  const shift = (days: number) => { const d = new Date(); d.setDate(d.getDate() + days); return iso(d); };

  const y = month.getFullYear();
  const m = month.getMonth();
  const offset = (new Date(y, m, 1).getDay() + 6) % 7;
  const count = new Date(y, m + 1, 0).getDate();
  const cells: (number | null)[] = [...Array(offset).fill(null), ...Array.from({ length: count }, (_, i) => i + 1)];
  while (cells.length % 7) cells.push(null);
  const lastYear = (parseIso(max) ?? new Date(new Date().getFullYear() + 10, 0, 1)).getFullYear();
  const firstYear = (parseIso(min) ?? new Date(1950, 0, 1)).getFullYear();
  const yearList = Array.from({ length: Math.max(1, lastYear - firstYear + 1) }, (_, i) => lastYear - i);

  return (
    <View>
      <FieldButton label={`${label}${required ? ' *' : ''}`} text={formatDateValue(value)} placeholder={placeholder} icon="calendar" error={error} hint={hint} onPress={show} />
      <PickerSheet visible={open} title={label} onClose={() => setOpen(false)}>
        <View style={{ flexDirection: 'row', alignItems: 'center', justifyContent: 'space-between' }}>
          <Pressable onPress={() => setMonth(new Date(y, m - 1, 1))} hitSlop={12} disabled={years} style={{ opacity: years ? 0.3 : 1 }}><Feather name="chevron-left" size={22} color={c.text} /></Pressable>
          <Pressable onPress={() => setYears((x) => !x)} hitSlop={8} style={{ flexDirection: 'row', alignItems: 'center', gap: 4 }} accessibilityLabel="Choose month and year">
            <Txt variant="subtitle">{MONTHS[m]} {y}</Txt>
            <Feather name={years ? 'chevron-up' : 'chevron-down'} size={18} color={c.textMuted} />
          </Pressable>
          <Pressable onPress={() => setMonth(new Date(y, m + 1, 1))} hitSlop={12} disabled={years} style={{ opacity: years ? 0.3 : 1 }}><Feather name="chevron-right" size={22} color={c.text} /></Pressable>
        </View>
        {years ? (
          <ScrollView style={{ maxHeight: 320 }} contentContainerStyle={{ gap: spacing.md }}>
            <View style={{ flexDirection: 'row', flexWrap: 'wrap' }}>
              {MONTHS.map((name, i) => (
                <Pressable key={name} onPress={() => { setMonth(new Date(y, i, 1)); setYears(false); }} style={{ width: '25%', paddingVertical: 10, alignItems: 'center', borderRadius: radius.md, backgroundColor: i === m ? c.primarySoft : undefined }}>
                  <Txt weight={i === m ? '700' : '500'}>{name.slice(0, 3)}</Txt>
                </Pressable>
              ))}
            </View>
            <View style={{ flexDirection: 'row', flexWrap: 'wrap' }}>
              {yearList.map((year) => (
                <Pressable key={year} onPress={() => setMonth(new Date(year, m, 1))} style={{ width: '25%', paddingVertical: 10, alignItems: 'center', borderRadius: radius.md, backgroundColor: year === y ? c.primary : undefined }}>
                  <Txt weight={year === y ? '700' : '500'} style={year === y ? { color: c.primaryText } : undefined}>{year}</Txt>
                </Pressable>
              ))}
            </View>
          </ScrollView>
        ) : (
          <View>
            <View style={{ flexDirection: 'row' }}>
              {WEEKDAYS.map((w) => <Txt key={w} variant="caption" tone="faint" center style={{ width: `${100 / 7}%` }}>{w}</Txt>)}
            </View>
            <View style={{ flexDirection: 'row', flexWrap: 'wrap', marginTop: 4 }}>
              {cells.map((day, i) => {
                if (!day) {
                  return <View key={`b${i}`} style={{ width: `${100 / 7}%`, height: 44 }} />;
                }
                const key = `${y}-${pad(m + 1)}-${pad(day)}`;
                const on = key === value;
                const ok = allowed(key);
                return (
                  <View key={key} style={{ width: `${100 / 7}%`, height: 44, alignItems: 'center', justifyContent: 'center' }}>
                    <Pressable disabled={!ok} onPress={() => pick(key)} accessibilityLabel={formatDateValue(key)} style={{ width: 40, height: 40, borderRadius: 20, alignItems: 'center', justifyContent: 'center', backgroundColor: on ? c.primary : undefined, borderWidth: key === today && !on ? 1 : 0, borderColor: c.accent, opacity: ok ? 1 : 0.3 }}>
                      <Txt weight={on || key === today ? '700' : '500'} style={on ? { color: c.primaryText } : undefined}>{day}</Txt>
                    </Pressable>
                  </View>
                );
              })}
            </View>
          </View>
        )}
        <View style={{ flexDirection: 'row', flexWrap: 'wrap', alignItems: 'center', gap: spacing.lg }}>
          {(quick ? ([['Today', 0], ['Tomorrow', 1], ['+7 days', 7], ['+14 days', 14]] as const) : ([['Today', 0]] as const)).map(([t, n]) => {
            const day = shift(n);
            return allowed(day) ? <Pressable key={t} onPress={() => pick(day)} hitSlop={6}><Txt variant="label" tone="accent">{t}</Txt></Pressable> : null;
          })}
          {!required && value ? <Pressable onPress={() => pick('')} hitSlop={6} style={{ marginLeft: 'auto' }}><Txt variant="label" tone="danger">Clear</Txt></Pressable> : null}
        </View>
      </PickerSheet>
    </View>
  );
}

/** "9:30 AM" for an HH:MM value. */
export function formatTimeValue(value?: string | null): string {
  const t = /^(\d{1,2}):(\d{2})/.exec(value ?? '');
  if (!t) return '';
  const h = Number(t[1]);
  return `${h % 12 || 12}:${t[2]} ${h < 12 ? 'AM' : 'PM'}`;
}

/** Time field (HH:MM, 24h as the web sends it): hour and minute grids. */
export function TimeField({ label, value, onChange, error, hint, required }: { label: string; value?: string | null; onChange: (v: string) => void; error?: string; hint?: string; required?: boolean }) {
  const { c, spacing, radius } = useTheme();
  const [open, setOpen] = useState(false);
  const t = /^(\d{1,2}):(\d{2})/.exec(value ?? '');
  const hour = t ? Number(t[1]) : null;
  const minute = t ? Number(t[2]) : null;
  const set = (h: number, mi: number) => onChange(`${pad(h)}:${pad(mi)}`);
  const cell = (on: boolean) => ({ width: `${100 / 6}%` as const, paddingVertical: 10, alignItems: 'center' as const, borderRadius: radius.md, backgroundColor: on ? c.primary : undefined });

  return (
    <View>
      <FieldButton label={`${label}${required ? ' *' : ''}`} text={formatTimeValue(value)} placeholder="Select time" icon="clock" error={error} hint={hint} onPress={() => setOpen(true)} />
      <PickerSheet visible={open} title={label} onClose={() => setOpen(false)} closeLabel="Done">
        <ScrollView contentContainerStyle={{ gap: spacing.md }}>
          <Txt variant="label" tone="muted">Hour</Txt>
          <View style={{ flexDirection: 'row', flexWrap: 'wrap' }}>
            {Array.from({ length: 24 }, (_, i) => (i + 7) % 24).map((h) => (
              <Pressable key={h} onPress={() => set(h, minute ?? 0)} style={cell(h === hour)}>
                <Txt variant="label" style={h === hour ? { color: c.primaryText } : undefined}>{`${h % 12 || 12} ${h < 12 ? 'AM' : 'PM'}`}</Txt>
              </Pressable>
            ))}
          </View>
          <Txt variant="label" tone="muted">Minute</Txt>
          <View style={{ flexDirection: 'row', flexWrap: 'wrap' }}>
            {Array.from({ length: 12 }, (_, i) => i * 5).map((mi) => (
              <Pressable key={mi} onPress={() => { set(hour ?? 9, mi); setOpen(false); }} style={cell(mi === minute)}>
                <Txt variant="label" style={mi === minute ? { color: c.primaryText } : undefined}>{`:${pad(mi)}`}</Txt>
              </Pressable>
            ))}
          </View>
          {!required && value ? <Pressable onPress={() => { onChange(''); setOpen(false); }} hitSlop={6}><Txt variant="label" tone="danger">Clear time</Txt></Pressable> : null}
        </ScrollView>
      </PickerSheet>
    </View>
  );
}

/** Year picker, newest first (default 1950 to this year, the range the web accepts for years). */
export function YearField({ label, value, onChange, error, hint, required, min = 1950, max = new Date().getFullYear(), placeholder = 'Select year' }: { label: string; value?: number | string | null; onChange: (v: number | null) => void; error?: string; hint?: string; required?: boolean; min?: number; max?: number; placeholder?: string }) {
  const options = useMemo(() => Array.from({ length: Math.max(0, max - min + 1) }, (_, i) => ({ value: max - i, label: String(max - i) })), [min, max]);
  return <Picker label={label} required={required} value={value ? Number(value) : null} options={options} onChange={(x) => onChange(x === null ? null : Number(x))} placeholder={placeholder} error={error} hint={hint} />;
}

export function SwitchRow({ label, hint, value, onChange }: { label: string; hint?: string; value: boolean; onChange: (v: boolean) => void }) {
  const { c } = useTheme();
  return (
    <View style={{ flexDirection: 'row', alignItems: 'center', gap: 12 }}>
      <View style={{ flex: 1 }}>
        <Txt variant="label">{label}</Txt>
        {hint ? <Txt variant="caption" tone="muted">{hint}</Txt> : null}
      </View>
      <Switch value={value} onValueChange={onChange} trackColor={{ true: c.primary, false: c.borderStrong }} />
    </View>
  );
}

/**
 * Form screen: fields + a sticky submit button. `submit` runs the API call; validation errors from
 * the web FormRequest are passed back per field, other errors shown on top.
 */
export function useForm<T extends Record<string, any>>(initial: T) {
  const [values, setValues] = useState<T>(initial);
  const [errors, setErrors] = useState<Record<string, string>>({});
  const [message, setMessage] = useState<{ tone: 'success' | 'danger'; text: string } | null>(null);
  const [busy, setBusy] = useState(false);

  const set = <K extends keyof T>(key: K, value: T[K]) => setValues((v) => ({ ...v, [key]: value }));
  const submit = async (fn: (values: T) => Promise<unknown>, onDone?: (result: any) => void) => {
    setBusy(true);
    setErrors({});
    setMessage(null);
    try {
      const result = await fn(values);
      onDone?.(result);
    } catch (e) {
      const f = fieldErrors(e);
      setErrors(f);
      setMessage({ tone: 'danger', text: Object.keys(f).length ? Object.values(f)[0] : errorMessage(e) });
    } finally {
      setBusy(false);
    }
  };

  return { values, setValues, set, errors, message, setMessage, busy, submit };
}

export function FormScreen({ children, submitLabel, onSubmit, busy, message }: { children: ReactNode; submitLabel: string; onSubmit: () => void; busy: boolean; message?: { tone: 'success' | 'danger'; text: string } | null }) {
  const { spacing } = useTheme();
  return (
    <Screen edges={[]} footer={<Button title={submitLabel} full size="lg" loading={busy} onPress={onSubmit} />}>
      <View style={{ gap: spacing.lg }}>
        {message ? <Alert tone={message.tone} message={message.text} /> : null}
        {children}
      </View>
    </Screen>
  );
}
