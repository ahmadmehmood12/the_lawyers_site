import { Feather } from '@expo/vector-icons';
import { useRoute, type RouteProp } from '@react-navigation/native';
import { useEffect, useRef, useState, type ComponentRef, type ReactNode } from 'react';
import { KeyboardAvoidingView, Modal, Platform, Pressable, Alert as RNAlert, ScrollView, View } from 'react-native';

import { apiClient, errorMessage, fieldErrors, openFile, postFile, webDelete, webPage, webPost, webPut, type Envelope, type LaravelPage, type Option } from '@/api';
import { Alert, Badge, Button, Card, Chip, EmptyState, ErrorState, Input, Loading, Picker, Screen, SectionHeader, SkeletonCard, SwitchRow, Txt } from '@/components';
import { useDebouncedValue } from '@/hooks/useDebouncedValue';
import { useQuery } from '@/hooks/useQuery';
import { formatDate } from '@/lib/format';
import { categoryIcon, formatValue, initialInputs, LEGAL_TOOLS, statusLabel, toolIcon, type GuideRow, type InputLine, type Inputs, type SavedCalculation, type SavedCalculationRow, type SectionRow, type TermRow, type ToolResult, type ToolSchema, type ToolSummary } from '@/lib/legalTools';
import { useAppNavigation, type RootStackParamList } from '@/navigation/types';
import { useTheme } from '@/theme';
import { AboutTool, ToolForm, ToolResultView } from './LegalToolForm';

type HomePage = {
  categories: { key: string; name: string; description: string; icon: string }[];
  tools: ToolSummary[];
  recentTools: ToolSummary[];
  popularTools: ToolSummary[];
  recentTerms: TermRow[];
  guides: GuideRow[];
  counts: { terms: number; acts: number; sections: number; saved: number };
  q: string;
  results: { tools: ToolSummary[]; terms: TermRow[]; sections: SectionRow[]; guides: GuideRow[] } | null;
};

const statusTone = (s: ToolResult['status']) => (s === 'ok' ? 'success' : s === 'manual_review' ? 'warning' : 'danger') as 'success' | 'warning' | 'danger';

/** Legal Tools home (web Workspace/LegalTools/Index): search, categories, recent and popular tools, dictionary and library. */
export function LegalToolsHomeScreen() {
  const nav = useAppNavigation();
  const { c, spacing, radius } = useTheme();
  const [search, setSearch] = useState('');
  const q = useDebouncedValue(search.trim(), 350);
  const page = useQuery(() => webPage<HomePage>(LEGAL_TOOLS, { q: q || undefined }), [q]);
  const d = page.data;

  const openTool = (t: ToolSummary) => nav.navigate('LegalTool', { key: t.key, name: t.name });
  const tile = (icon: keyof typeof Feather.glyphMap, label: string, meta: string, onPress: () => void) => (
    <Pressable key={label} onPress={onPress} style={{ flex: 1, padding: spacing.md, borderRadius: radius.lg, backgroundColor: c.surface, borderWidth: 1, borderColor: c.border, gap: 6 }}>
      <Feather name={icon} size={20} color={c.primary} />
      <Txt variant="label" numberOfLines={1}>{label}</Txt>
      <Txt variant="caption" tone="muted">{meta}</Txt>
    </Pressable>
  );

  return (
    <Screen edges={[]} refreshing={page.refreshing} onRefresh={page.refresh}>
      <View style={{ gap: spacing.lg }}>
        <Input icon="search" placeholder="Search tools, terms (bail, khula), sections (497)…" value={search} onChangeText={setSearch} autoCapitalize="none" returnKeyType="search" />
        {page.loading && !d ? <SkeletonCard /> : page.error || !d ? <ErrorState message={page.error ?? undefined} onRetry={page.reload} /> : d.results ? (
          <SearchResults results={d.results} onTool={openTool} />
        ) : (
          <>
            <View style={{ flexDirection: 'row', gap: spacing.sm }}>
              {tile('book', 'Dictionary', `${d.counts.terms} terms`, () => nav.navigate('LegalDictionary'))}
              {tile('book-open', 'Library', `${d.counts.sections} sections`, () => nav.navigate('LegalLibrary'))}
              {tile('save', 'Saved', `${d.counts.saved} saved`, () => nav.navigate('LegalCalculations'))}
            </View>

            {d.recentTools.length ? (
              <View style={{ gap: spacing.sm }}>
                <SectionHeader title="Recently used" />
                <ScrollView horizontal showsHorizontalScrollIndicator={false} contentContainerStyle={{ gap: spacing.sm }}>
                  {d.recentTools.map((t) => <Chip key={t.key} label={t.name} icon={toolIcon(t.key)} onPress={() => openTool(t)} />)}
                </ScrollView>
              </View>
            ) : null}

            {d.categories.filter((cat) => d.tools.some((t) => t.category === cat.key)).map((cat) => (
              <View key={cat.key} style={{ gap: spacing.sm }}>
                <View style={{ flexDirection: 'row', alignItems: 'center', gap: spacing.sm }}>
                  <Feather name={categoryIcon(cat.key)} size={16} color={c.accentText} />
                  <Txt variant="subtitle" style={{ flex: 1 }}>{cat.name}</Txt>
                </View>
                {d.tools.filter((t) => t.category === cat.key).map((t) => <ToolCard key={t.key} tool={t} onPress={() => openTool(t)} />)}
              </View>
            ))}

            {d.guides.length ? (
              <View style={{ gap: spacing.sm }}>
                <SectionHeader title="Practice guides" />
                {d.guides.map((g) => (
                  <Card key={g.slug} onPress={() => nav.navigate('LegalGuide', { slug: g.slug })}>
                    <Txt variant="label">{g.title}</Txt>
                    <Txt variant="caption" tone="muted" numberOfLines={2}>{g.summary}</Txt>
                  </Card>
                ))}
              </View>
            ) : null}

            {d.recentTerms.length ? (
              <View style={{ gap: spacing.sm }}>
                <SectionHeader title="Recently viewed terms" actionLabel="Dictionary" onAction={() => nav.navigate('LegalDictionary')} />
                <View style={{ flexDirection: 'row', flexWrap: 'wrap', gap: spacing.sm }}>
                  {d.recentTerms.map((t) => <Chip key={t.slug} label={t.term} onPress={() => nav.navigate('LegalTerm', { slug: t.slug })} />)}
                </View>
              </View>
            ) : null}

            <Txt variant="caption" tone="faint">Legal Tools give estimates and general information, not legal advice. Rates, fees and periods come from rules reviewed by the Da Barrister legal team; always check the current law and notifications.</Txt>
          </>
        )}
      </View>
    </Screen>
  );
}

function ToolCard({ tool, onPress }: { tool: ToolSummary; onPress: () => void }) {
  const { c, spacing } = useTheme();
  return (
    <Card onPress={onPress}>
      <View style={{ flexDirection: 'row', gap: spacing.md, alignItems: 'center' }}>
        <View style={{ width: 40, height: 40, borderRadius: 12, backgroundColor: c.primarySoft, alignItems: 'center', justifyContent: 'center' }}>
          <Feather name={toolIcon(tool.key)} size={19} color={c.primary} />
        </View>
        <View style={{ flex: 1 }}>
          <Txt variant="label">{tool.name}</Txt>
          <Txt variant="caption" tone="muted" numberOfLines={2}>{tool.description}</Txt>
        </View>
        <Feather name="chevron-right" size={18} color={c.textFaint} />
      </View>
    </Card>
  );
}

function SearchResults({ results, onTool }: { results: NonNullable<HomePage['results']>; onTool: (t: ToolSummary) => void }) {
  const nav = useAppNavigation();
  const { spacing } = useTheme();
  const empty = !results.tools.length && !results.terms.length && !results.sections.length && !results.guides.length;
  if (empty) {
    return <EmptyState icon="search" title="Nothing found" message="Try a section number (e.g. 497), an English or Urdu term, or the name of a calculator." />;
  }
  return (
    <View style={{ gap: spacing.lg }}>
      {results.tools.length ? <View style={{ gap: spacing.sm }}><SectionHeader title="Calculators" />{results.tools.map((t) => <ToolCard key={t.key} tool={t} onPress={() => onTool(t)} />)}</View> : null}
      {results.terms.length ? (
        <View style={{ gap: spacing.sm }}>
          <SectionHeader title="Dictionary" />
          {results.terms.map((t) => <TermCard key={t.slug} term={t} onPress={() => nav.navigate('LegalTerm', { slug: t.slug })} />)}
        </View>
      ) : null}
      {results.sections.length ? (
        <View style={{ gap: spacing.sm }}>
          <SectionHeader title="Statute sections" />
          {results.sections.map((s) => <SectionCard key={s.id} section={s} onPress={() => s.act && nav.navigate('LegalSection', { act: s.act.slug, id: s.id })} />)}
        </View>
      ) : null}
      {results.guides.length ? (
        <View style={{ gap: spacing.sm }}>
          <SectionHeader title="Practice guides" />
          {results.guides.map((g) => <Card key={g.slug} onPress={() => nav.navigate('LegalGuide', { slug: g.slug })}><Txt variant="label">{g.title}</Txt><Txt variant="caption" tone="muted" numberOfLines={2}>{g.summary}</Txt></Card>)}
        </View>
      ) : null}
    </View>
  );
}

/** A dictionary term row (English term, Urdu term, category, summary). */
export function TermCard({ term, onPress }: { term: TermRow; onPress: () => void }) {
  const { spacing } = useTheme();
  return (
    <Card onPress={onPress}>
      <View style={{ flexDirection: 'row', alignItems: 'center', gap: spacing.sm }}>
        <Txt variant="label" style={{ flex: 1 }}>{term.term}</Txt>
        {term.term_ur ? <Txt variant="label" tone="accent" style={{ writingDirection: 'rtl' }}>{term.term_ur}</Txt> : null}
      </View>
      <Txt variant="caption" tone="faint">{term.category_label}</Txt>
      <Txt variant="caption" tone="muted" numberOfLines={2} style={{ marginTop: 2 }}>{term.summary}</Txt>
    </Card>
  );
}

/** A statute section row (number, heading, act, excerpt). */
export function SectionCard({ section, onPress }: { section: SectionRow; onPress: () => void }) {
  const { spacing } = useTheme();
  return (
    <Card onPress={onPress}>
      <View style={{ flexDirection: 'row', gap: spacing.sm }}>
        <Badge label={section.number} tone="info" />
        <Txt variant="label" style={{ flex: 1 }} numberOfLines={2}>{section.heading}</Txt>
      </View>
      {section.act ? <Txt variant="caption" tone="faint" style={{ marginTop: 4 }}>{[section.act.short_title ?? section.act.title, section.act.year].filter(Boolean).join(', ')}</Txt> : null}
      <Txt variant="caption" tone="muted" numberOfLines={2} style={{ marginTop: 2 }}>{section.excerpt}</Txt>
    </Card>
  );
}

type ToolPage = {
  tool: ToolSchema;
  editing: { id: number; title: string; reference: string | null; inputs: Inputs } | null;
  guide: { slug: string; title: string; summary: string } | null;
  saved: { id: number; title: string; status: ToolResult['status']; updated_at: string }[];
  related: ToolSummary[];
};
type Calculated = { result: ToolResult; inputs: Inputs; input_summary: InputLine[] };

/** One calculator (web Workspace/LegalTools/Tool): schema form, server calculation, result, save / update and PDF. */
export function LegalToolScreen() {
  const { params } = useRoute<RouteProp<RootStackParamList, 'LegalTool'>>();
  const nav = useAppNavigation();
  const { spacing } = useTheme();
  const page = useQuery(() => webPage<ToolPage>(`${LEGAL_TOOLS}/${params.key}`, { calculation: params.calculationId }), [params.key, params.calculationId]);
  const [values, setValues] = useState<Inputs>({});
  const [errors, setErrors] = useState<Record<string, string>>({});
  const [notice, setNotice] = useState<{ tone: 'success' | 'danger'; text: string } | null>(null);
  const [calc, setCalc] = useState<Calculated | null>(null);
  const [stale, setStale] = useState(false);
  const [busy, setBusy] = useState<'calc' | 'pdf' | 'update' | null>(null);
  const [saving, setSaving] = useState(false);
  const [pdfOpen, setPdfOpen] = useState(false);
  const scroll = useRef<ComponentRef<typeof ScrollView>>(null);
  const resultY = useRef(0);

  useEffect(() => {
    if (page.data) {
      setValues(initialInputs(page.data.tool, page.data.editing?.inputs));
      nav.setOptions({ title: page.data.editing ? 'Edit inputs' : page.data.tool.name });
    }
  }, [page.data, nav]);

  if (page.loading) {
    return <Loading />;
  }
  if (page.error || !page.data) {
    return <Screen><ErrorState message={page.error ?? undefined} onRetry={page.reload} /></Screen>;
  }
  const { tool, editing } = page.data;

  const change = (next: Inputs) => {
    setValues(next);
    if (calc) {
      setStale(true);
    }
  };

  const calculate = async () => {
    setBusy('calc');
    setErrors({});
    setNotice(null);
    try {
      const res = await apiClient.post<Envelope<Calculated>>(`/v1${LEGAL_TOOLS}/${tool.key}/calculate`, { inputs: values });
      setCalc(res.data);
      setStale(false);
      setTimeout(() => scroll.current?.scrollTo({ y: resultY.current, animated: true }), 150);
    } catch (e) {
      const f = fieldErrors(e);
      setErrors(f);
      setNotice({ tone: 'danger', text: Object.keys(f).length ? 'Please fix the highlighted fields.' : errorMessage(e, 'The calculation failed. Please try again.') });
    } finally {
      setBusy(null);
    }
  };

  const updateSaved = async () => {
    if (!editing) {
      return;
    }
    setBusy('update');
    setErrors({});
    try {
      await webPut(`${LEGAL_TOOLS}/calculations/${editing.id}`, { title: editing.title, reference: editing.reference, inputs: values });
      nav.goBack();
    } catch (e) {
      const f = fieldErrors(e);
      setErrors(f);
      setNotice({ tone: 'danger', text: Object.keys(f).length ? 'Please fix the highlighted fields.' : errorMessage(e) });
    } finally {
      setBusy(null);
    }
  };

  const sharePdf = async (includePersonal: boolean) => {
    setPdfOpen(false);
    setBusy('pdf');
    try {
      await postFile(`${LEGAL_TOOLS}/${tool.key}/pdf`, { inputs: values, include_personal: includePersonal }, `${tool.key}.pdf`);
    } catch (e) {
      setNotice({ tone: 'danger', text: errorMessage(e, 'The PDF could not be created. Calculate again and retry.') });
    } finally {
      setBusy(null);
    }
  };

  return (
    <KeyboardAvoidingView style={{ flex: 1 }} behavior={Platform.OS === 'ios' ? 'padding' : undefined} keyboardVerticalOffset={90}>
      <ScrollView ref={scroll} contentContainerStyle={{ padding: spacing.lg, gap: spacing.lg, paddingBottom: 48 }} keyboardShouldPersistTaps="handled">
        <Txt variant="caption" tone="muted">{tool.description}</Txt>
        {editing ? <Alert tone="info" message={`Editing “${editing.title}”. Calculate to check the result, then update the saved calculation.`} /> : null}
        <AboutTool about={tool.about} />
        {page.data.guide ? (
          <Card onPress={() => nav.navigate('LegalGuide', { slug: page.data!.guide!.slug })}>
            <Txt variant="caption" tone="accent">Practice guide</Txt>
            <Txt variant="label">{page.data.guide.title}</Txt>
          </Card>
        ) : null}

        <ToolForm fields={tool.fields} values={values} onChange={change} errors={errors} />
        {notice ? <Alert tone={notice.tone} message={notice.text} /> : null}
        <View style={{ flexDirection: 'row', gap: spacing.sm }}>
          <Button title={calc ? 'Recalculate' : 'Calculate'} icon="activity" style={{ flex: 1 }} loading={busy === 'calc'} onPress={() => void calculate()} />
          <Button title="Reset" variant="ghost" onPress={() => { setValues(initialInputs(tool)); setCalc(null); setErrors({}); setNotice(null); }} />
        </View>

        {calc ? (
          <View onLayout={(e) => { resultY.current = e.nativeEvent.layout.y; }} style={{ gap: spacing.lg }}>
            {stale ? <Alert tone="warning" message="Inputs changed. Calculate again to update the result." /> : null}
            <View style={{ flexDirection: 'row', gap: spacing.sm, flexWrap: 'wrap' }}>
              {editing ? <Button title="Update saved" icon="save" size="sm" loading={busy === 'update'} disabled={stale} onPress={() => void updateSaved()} /> : null}
              <Button title={editing ? 'Save as new' : 'Save'} icon="bookmark" size="sm" variant={editing ? 'secondary' : 'primary'} disabled={stale} onPress={() => setSaving(true)} />
              <Button title="PDF / print" icon="printer" size="sm" variant="secondary" loading={busy === 'pdf'} disabled={stale} onPress={() => setPdfOpen(true)} />
            </View>
            <ToolResultView result={calc.result} inputs={calc.input_summary} />
          </View>
        ) : null}

        {page.data.saved.length && !editing ? (
          <View style={{ gap: spacing.sm }}>
            <SectionHeader title="Your saved calculations" actionLabel="All" onAction={() => nav.navigate('LegalCalculations', { tool: tool.key })} />
            {page.data.saved.map((s) => (
              <Card key={s.id} onPress={() => nav.navigate('LegalCalculation', { id: s.id })}>
                <View style={{ flexDirection: 'row', alignItems: 'center', gap: spacing.sm }}>
                  <Txt variant="label" style={{ flex: 1 }} numberOfLines={1}>{s.title}</Txt>
                  <Txt variant="caption" tone="faint">{formatDate(s.updated_at.slice(0, 10))}</Txt>
                </View>
              </Card>
            ))}
          </View>
        ) : null}

        {page.data.related.length ? (
          <View style={{ gap: spacing.sm }}>
            <SectionHeader title="Related tools" />
            <View style={{ flexDirection: 'row', flexWrap: 'wrap', gap: spacing.sm }}>
              {page.data.related.map((t) => <Chip key={t.key} label={t.name} icon={toolIcon(t.key)} onPress={() => nav.push('LegalTool', { key: t.key, name: t.name })} />)}
            </View>
          </View>
        ) : null}
      </ScrollView>
      <SaveSheet
        visible={saving}
        initialTitle={editing ? `${editing.title} (copy)` : tool.name}
        onClose={() => setSaving(false)}
        onSave={async (title, reference) => {
          const r = await webPost(`${LEGAL_TOOLS}/calculations`, { tool: tool.key, title, reference: reference || null, inputs: values });
          setSaving(false);
          const id = Number(r.params.calculation);
          if (id) {
            nav.replace('LegalCalculation', { id });
          }
        }}
      />
      <PdfSheet visible={pdfOpen} onClose={() => setPdfOpen(false)} onConfirm={(p) => void sharePdf(p)} />
    </KeyboardAvoidingView>
  );
}

function Sheet({ visible, title, onClose, children }: { visible: boolean; title: string; onClose: () => void; children: ReactNode }) {
  const { c, spacing, radius } = useTheme();
  return (
    <Modal visible={visible} animationType="slide" transparent onRequestClose={onClose}>
      <KeyboardAvoidingView behavior={Platform.OS === 'ios' ? 'padding' : undefined} style={{ flex: 1, justifyContent: 'flex-end', backgroundColor: c.overlay }}>
        <Pressable style={{ flex: 1 }} onPress={onClose} />
        <View style={{ backgroundColor: c.surface, borderTopLeftRadius: radius.xl, borderTopRightRadius: radius.xl, padding: spacing.lg, gap: spacing.md, paddingBottom: spacing.xl }}>
          <View style={{ flexDirection: 'row', justifyContent: 'space-between', alignItems: 'center' }}>
            <Txt variant="heading">{title}</Txt>
            <Pressable onPress={onClose} hitSlop={10}><Feather name="x" size={22} color={c.text} /></Pressable>
          </View>
          {children}
        </View>
      </KeyboardAvoidingView>
    </Modal>
  );
}

function SaveSheet({ visible, initialTitle, onClose, onSave }: { visible: boolean; initialTitle: string; onClose: () => void; onSave: (title: string, reference: string) => Promise<void> }) {
  const [title, setTitle] = useState(initialTitle);
  const [reference, setReference] = useState('');
  const [busy, setBusy] = useState(false);
  const [errors, setErrors] = useState<Record<string, string>>({});
  const [message, setMessage] = useState<string | null>(null);
  useEffect(() => {
    if (visible) {
      setTitle(initialTitle);
      setReference('');
      setErrors({});
      setMessage(null);
    }
  }, [visible, initialTitle]);
  const submit = async () => {
    setBusy(true);
    setErrors({});
    setMessage(null);
    try {
      await onSave(title, reference);
    } catch (e) {
      const f = fieldErrors(e);
      setErrors(f);
      setMessage(f.title || f.reference ? null : Object.keys(f).length ? 'Some inputs are invalid. Calculate again and fix the highlighted fields.' : errorMessage(e));
    } finally {
      setBusy(false);
    }
  };
  return (
    <Sheet visible={visible} title="Save calculation" onClose={onClose}>
      <Txt variant="caption" tone="muted">Saved calculations are private to you and stored encrypted.</Txt>
      {message ? <Alert tone="danger" message={message} /> : null}
      <Input label="Title *" value={title} onChangeText={setTitle} maxLength={160} error={errors.title} />
      <Input label="Matter / client reference" value={reference} onChangeText={setReference} maxLength={255} error={errors.reference} hint="Optional. Left out of PDFs unless you choose to include names and matter details." />
      <Button title="Save" icon="bookmark" full loading={busy} onPress={() => void submit()} />
    </Sheet>
  );
}

function PdfSheet({ visible, onClose, onConfirm }: { visible: boolean; onClose: () => void; onConfirm: (includePersonal: boolean) => void }) {
  const [personal, setPersonal] = useState(false);
  return (
    <Sheet visible={visible} title="PDF report" onClose={onClose}>
      <SwitchRow label="Include names, matter reference and my name" hint="Left unticked, personal details are withheld so the PDF can be shared safely." value={personal} onChange={setPersonal} />
      <Button title="Create PDF" icon="file-text" full onPress={() => onConfirm(personal)} />
    </Sheet>
  );
}

type CalculationsPage = { calculations: LaravelPage<SavedCalculationRow>; filters: { tool: string | null; q: string | null }; tools: Option<string>[] };

/** Saved calculations (web Workspace/LegalTools/Calculations): only the member's own, filter by tool, search. */
export function LegalCalculationsScreen() {
  const { params } = useRoute<RouteProp<RootStackParamList, 'LegalCalculations'>>();
  const nav = useAppNavigation();
  const { spacing } = useTheme();
  const [tool, setTool] = useState<string | null>(params?.tool ?? null);
  const [search, setSearch] = useState('');
  const q = useDebouncedValue(search.trim(), 350);
  const [pageNo, setPageNo] = useState(1);
  const [rows, setRows] = useState<SavedCalculationRow[]>([]);
  const page = useQuery(() => webPage<CalculationsPage>(`${LEGAL_TOOLS}/calculations`, { tool: tool ?? undefined, q: q || undefined, page: pageNo }), [tool, q, pageNo]);

  useEffect(() => setPageNo(1), [tool, q]);
  useEffect(() => {
    if (page.data) {
      const c = page.data.calculations;
      setRows((prev) => (c.current_page === 1 ? c.data : [...prev, ...c.data.filter((r) => !prev.some((p) => p.id === r.id))]));
    }
  }, [page.data]);

  return (
    <Screen edges={[]} refreshing={page.refreshing} onRefresh={() => { setPageNo(1); void page.refresh(); }}>
      <View style={{ gap: spacing.md }}>
        <Input icon="search" placeholder="Search by title" value={search} onChangeText={setSearch} />
        <Picker label="Tool" value={tool} options={page.data?.tools ?? []} onChange={(v) => setTool(v ? String(v) : null)} placeholder="All tools" />
        {page.loading && !rows.length ? <SkeletonCard /> : page.error && !rows.length ? <ErrorState message={page.error} onRetry={page.reload} /> : !rows.length ? (
          <EmptyState icon="bookmark" title="No saved calculations" message="Run any calculator and choose Save to keep the result here." actionLabel="Open Legal Tools" onAction={() => nav.navigate('LegalTools')} />
        ) : (
          <View style={{ gap: spacing.sm }}>
            {rows.map((r) => (
              <Card key={r.id} onPress={() => nav.navigate('LegalCalculation', { id: r.id })}>
                <View style={{ flexDirection: 'row', alignItems: 'center', gap: spacing.sm }}>
                  <Txt variant="label" style={{ flex: 1 }} numberOfLines={1}>{r.title}</Txt>
                  {r.status !== 'ok' ? <Badge label="Verify" tone={statusTone(r.status)} /> : null}
                </View>
                <Txt variant="caption" tone="muted">{r.tool_name}</Txt>
                {r.headline ? <Txt variant="caption" weight="600" style={{ marginTop: 2 }}>{`${r.headline.label}: ${formatValue(r.headline.value, r.headline.format)}`}</Txt> : null}
                <Txt variant="caption" tone="faint" style={{ marginTop: 2 }}>{formatDate(r.updated_at.slice(0, 10))}</Txt>
              </Card>
            ))}
            {page.data && page.data.calculations.current_page < page.data.calculations.last_page ? (
              <Button title="Load more" variant="ghost" loading={page.loading} onPress={() => setPageNo((n) => n + 1)} />
            ) : null}
          </View>
        )}
        <Txt variant="caption" tone="faint">Only you can see these. Open one to view, edit, duplicate, print or download it.</Txt>
      </View>
    </Screen>
  );
}

type CalculationPage = { calculation: SavedCalculation; tool: ToolSummary };

/** One saved calculation (web Workspace/LegalTools/Calculation): result, rename, edit inputs, recalculate, duplicate, PDF, delete. */
export function LegalCalculationScreen() {
  const { params } = useRoute<RouteProp<RootStackParamList, 'LegalCalculation'>>();
  const nav = useAppNavigation();
  const { spacing } = useTheme();
  const page = useQuery(() => webPage<CalculationPage>(`${LEGAL_TOOLS}/calculations/${params.id}`), [params.id]);
  const [title, setTitle] = useState('');
  const [reference, setReference] = useState('');
  const [busy, setBusy] = useState<string | null>(null);
  const [notice, setNotice] = useState<{ tone: 'success' | 'danger'; text: string } | null>(null);
  const [pdfOpen, setPdfOpen] = useState<'view' | 'share' | null>(null);

  useEffect(() => {
    if (page.data) {
      setTitle(page.data.calculation.title);
      setReference(page.data.calculation.reference ?? '');
      nav.setOptions({ title: page.data.calculation.tool_name });
    }
  }, [page.data, nav]);

  // Coming back from "Edit inputs" shows the updated result (the first focus is the initial load).
  const refreshRef = useRef(page.refresh);
  refreshRef.current = page.refresh;
  const focused = useRef(false);
  useEffect(() => nav.addListener('focus', () => {
    if (focused.current) {
      void refreshRef.current();
    }
    focused.current = true;
  }), [nav]);

  if (page.loading && !page.data) {
    return <Loading />;
  }
  if (page.error || !page.data) {
    return <Screen><ErrorState message={page.error ?? undefined} onRetry={page.reload} /></Screen>;
  }
  const calc = page.data.calculation;

  const run = async (key: string, fn: () => Promise<{ message: string; params: Record<string, string> }>, after?: (params: Record<string, string>) => void) => {
    setBusy(key);
    setNotice(null);
    try {
      const r = await fn();
      setNotice({ tone: 'success', text: r.message });
      if (after) {
        after(r.params);
      } else {
        void page.refresh();
      }
    } catch (e) {
      const f = fieldErrors(e);
      setNotice({ tone: 'danger', text: Object.values(f)[0] ?? errorMessage(e) });
    } finally {
      setBusy(null);
    }
  };
  const remove = () => RNAlert.alert('Delete this calculation?', 'This cannot be undone.', [
    { text: 'Cancel', style: 'cancel' },
    { text: 'Delete', style: 'destructive', onPress: () => void run('delete', () => webDelete(`${LEGAL_TOOLS}/calculations/${calc.id}`), () => nav.goBack()) },
  ]);
  const pdf = (includePersonal: boolean) => {
    const mode = pdfOpen;
    setPdfOpen(null);
    const query = includePersonal ? { include_personal: 1 } : undefined;
    if (mode === 'view') {
      nav.navigate('PdfViewer', { path: `${LEGAL_TOOLS}/calculations/${calc.id}/pdf`, title: calc.title, query, shareable: true });
    } else {
      setBusy('share');
      openFile(`${LEGAL_TOOLS}/calculations/${calc.id}/pdf`, `${calc.title}.pdf`, query).catch((e) => setNotice({ tone: 'danger', text: errorMessage(e) })).finally(() => setBusy(null));
    }
  };

  return (
    <Screen edges={[]} refreshing={page.refreshing} onRefresh={page.refresh}>
      <View style={{ gap: spacing.lg }}>
        {notice ? <Alert tone={notice.tone} message={notice.text} /> : null}
        <Card>
          <View style={{ flexDirection: 'row', alignItems: 'center', gap: spacing.sm, marginBottom: spacing.sm }}>
            <Badge label={statusLabel(calc.status)} tone={statusTone(calc.status)} />
            <Txt variant="caption" tone="faint" style={{ flex: 1, textAlign: 'right' }}>{`Saved ${formatDate(calc.updated_at.slice(0, 10))}`}</Txt>
          </View>
          <View style={{ gap: spacing.md }}>
            <Input label="Title" value={title} onChangeText={setTitle} maxLength={160} />
            <Input label="Matter / client reference" value={reference} onChangeText={setReference} maxLength={255} />
            {title !== calc.title || reference !== (calc.reference ?? '') ? (
              <Button title="Save changes" size="sm" icon="check" loading={busy === 'rename'} onPress={() => void run('rename', () => webPut(`${LEGAL_TOOLS}/calculations/${calc.id}`, { title, reference: reference || null }))} />
            ) : null}
          </View>
        </Card>
        <View style={{ flexDirection: 'row', flexWrap: 'wrap', gap: spacing.sm }}>
          <Button title="Edit inputs" icon="edit-2" size="sm" variant="secondary" onPress={() => nav.navigate('LegalTool', { key: calc.tool, calculationId: calc.id, name: calc.tool_name })} />
          <Button title="Recalculate" icon="refresh-cw" size="sm" variant="secondary" loading={busy === 'recalc'} onPress={() => void run('recalc', () => webPut(`${LEGAL_TOOLS}/calculations/${calc.id}`, { title: calc.title, reference: calc.reference, recalculate: true }))} />
          <Button title="Duplicate" icon="copy" size="sm" variant="secondary" loading={busy === 'dup'} onPress={() => void run('dup', () => webPost(`${LEGAL_TOOLS}/calculations/${calc.id}/duplicate`), (p) => p.calculation && nav.push('LegalCalculation', { id: Number(p.calculation) }))} />
          <Button title="View PDF" icon="file-text" size="sm" variant="secondary" onPress={() => setPdfOpen('view')} />
          <Button title="Share / print" icon="share" size="sm" variant="secondary" loading={busy === 'share'} onPress={() => setPdfOpen('share')} />
          <Button title="Delete" icon="trash-2" size="sm" variant="danger" loading={busy === 'delete'} onPress={remove} />
        </View>
        <Txt variant="caption" tone="faint">The result is kept as it was when saved. Choose Recalculate to apply the rules in force today.</Txt>
        <ToolResultView result={calc.result} inputs={calc.input_summary} />
      </View>
      <PdfSheet visible={pdfOpen !== null} onClose={() => setPdfOpen(null)} onConfirm={pdf} />
    </Screen>
  );
}
