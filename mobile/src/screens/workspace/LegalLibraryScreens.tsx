import { Feather } from '@expo/vector-icons';
import { useRoute, type RouteProp } from '@react-navigation/native';
import { useEffect, useState } from 'react';
import { Linking, Pressable, ScrollView, View } from 'react-native';

import { webPage, type LaravelPage, type Option } from '@/api';
import { Alert, Badge, Button, Card, Chip, EmptyState, ErrorState, Input, Loading, Screen, SectionHeader, SegmentedControl, SkeletonCard, Txt } from '@/components';
import { useDebouncedValue } from '@/hooks/useDebouncedValue';
import { useQuery } from '@/hooks/useQuery';
import { formatDate } from '@/lib/format';
import { LEGAL_TOOLS, toolIcon, type ActRow, type GuideRow, type SectionRow, type TermRow, type ToolSummary } from '@/lib/legalTools';
import { useAppNavigation, type RootStackParamList } from '@/navigation/types';
import { useTheme } from '@/theme';
import { SectionCard, TermCard } from './LegalToolsScreens';

const rtl = { writingDirection: 'rtl' as const, textAlign: 'right' as const };

/** Infinite "load more" over a Laravel paginator page: resets to page 1 when the filters change. */
function usePaged<T>(page: LaravelPage<T> | null | undefined, key: (row: T) => string | number) {
  const [rows, setRows] = useState<T[]>([]);
  useEffect(() => {
    if (!page) {
      setRows([]);
      return;
    }
    setRows((prev) => (page.current_page === 1 ? page.data : [...prev, ...page.data.filter((r) => !prev.some((p) => key(p) === key(r)))]));
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, [page]);
  return rows;
}

function ReviewNote({ reviewedAt, outdated, message }: { reviewedAt?: string | null; outdated?: boolean; message: string }) {
  if (outdated) {
    return <Alert tone="warning" message={message} />;
  }
  return reviewedAt ? <Txt variant="caption" tone="faint">{`Last reviewed ${formatDate(reviewedAt)}`}</Txt> : null;
}

type DictionaryPage = { terms: LaravelPage<TermRow>; filters: { q: string | null; category: string | null; letter: string | null }; categories: Option<string>[]; letters: string[] };

/** Legal dictionary (web Workspace/LegalTools/Dictionary): English and Urdu terms, by category or letter. */
export function LegalDictionaryScreen() {
  const nav = useAppNavigation();
  const { spacing } = useTheme();
  const [search, setSearch] = useState('');
  const q = useDebouncedValue(search.trim(), 350);
  const [category, setCategory] = useState<string | null>(null);
  const [letter, setLetter] = useState<string | null>(null);
  const [pageNo, setPageNo] = useState(1);
  useEffect(() => setPageNo(1), [q, category, letter]);
  const page = useQuery(() => webPage<DictionaryPage>(`${LEGAL_TOOLS}/dictionary`, { q: q || undefined, category: category ?? undefined, letter: letter ?? undefined, page: pageNo }), [q, category, letter, pageNo]);
  const rows = usePaged(page.data?.terms, (t) => t.slug);

  return (
    <Screen edges={[]} refreshing={page.refreshing} onRefresh={() => { setPageNo(1); void page.refresh(); }}>
      <View style={{ gap: spacing.md }}>
        <Input icon="search" placeholder="Search in English or Urdu, e.g. bail, خلع" value={search} onChangeText={setSearch} autoCapitalize="none" />
        <ScrollView horizontal showsHorizontalScrollIndicator={false} contentContainerStyle={{ gap: spacing.sm }}>
          <Chip label="All" selected={!category} onPress={() => setCategory(null)} />
          {page.data?.categories.map((c) => <Chip key={c.value} label={c.label} selected={category === c.value} onPress={() => setCategory(category === c.value ? null : c.value)} />)}
        </ScrollView>
        {page.data?.letters.length ? (
          <ScrollView horizontal showsHorizontalScrollIndicator={false} contentContainerStyle={{ gap: 6 }}>
            {page.data.letters.map((l) => <Chip key={l} label={l} selected={letter === l} onPress={() => setLetter(letter === l ? null : l)} />)}
          </ScrollView>
        ) : null}
        {page.loading && !rows.length ? <SkeletonCard /> : page.error && !rows.length ? <ErrorState message={page.error} onRetry={page.reload} /> : !rows.length ? (
          <EmptyState icon="book" title="No terms found" message="Try another spelling or search in Urdu." />
        ) : (
          <View style={{ gap: spacing.sm }}>
            <Txt variant="caption" tone="faint">{`${page.data?.terms.total ?? rows.length} terms`}</Txt>
            {rows.map((t) => <TermCard key={t.slug} term={t} onPress={() => nav.navigate('LegalTerm', { slug: t.slug })} />)}
            {page.data && page.data.terms.current_page < page.data.terms.last_page ? <Button title="Load more" variant="ghost" loading={page.loading} onPress={() => setPageNo((n) => n + 1)} /> : null}
          </View>
        )}
      </View>
    </Screen>
  );
}

type TermPage = {
  term: TermRow & { definition: string | null; definition_ur: string | null; provision: string | null; example: string | null; example_ur: string | null; source_reference: string | null; reviewed_at: string | null; outdated: boolean };
  related: TermRow[];
  guides: GuideRow[];
  tools: ToolSummary[];
};

/** One dictionary term: meaning in English and Urdu, the governing provision, an example and related items. */
export function LegalTermScreen() {
  const { params } = useRoute<RouteProp<RootStackParamList, 'LegalTerm'>>();
  const nav = useAppNavigation();
  const { spacing } = useTheme();
  const page = useQuery(() => webPage<TermPage>(`${LEGAL_TOOLS}/dictionary/${params.slug}`), [params.slug]);
  if (page.loading) {
    return <Loading />;
  }
  if (page.error || !page.data) {
    return <Screen><ErrorState message={page.error ?? undefined} onRetry={page.reload} /></Screen>;
  }
  const { term, related, guides, tools } = page.data;
  const block = (title: string, en: string | null, ur: string | null) => (en || ur ? (
    <Card>
      <Txt variant="label" style={{ marginBottom: spacing.sm }}>{title}</Txt>
      {en ? <Txt variant="body">{en}</Txt> : null}
      {ur ? <Txt variant="body" style={[rtl, { marginTop: en ? spacing.sm : 0 }]}>{ur}</Txt> : null}
    </Card>
  ) : null);

  return (
    <Screen edges={[]} refreshing={page.refreshing} onRefresh={page.refresh}>
      <View style={{ gap: spacing.lg }}>
        <View style={{ gap: 4 }}>
          <Badge label={term.category_label} tone="info" />
          <Txt variant="title">{term.term}</Txt>
          {term.term_ur ? <Txt variant="heading" tone="accent" style={rtl}>{term.term_ur}</Txt> : null}
        </View>
        <ReviewNote reviewedAt={term.reviewed_at} outdated={term.outdated} message="This entry is due for review. Check it against the current law." />
        {block('In simple English', term.summary, term.summary_ur)}
        {block('Meaning', term.definition, term.definition_ur)}
        {term.provision ? <Card><Txt variant="label">Relevant law</Txt><Txt variant="body" style={{ marginTop: 4 }}>{term.provision}</Txt></Card> : null}
        {block('Example', term.example, term.example_ur)}
        {term.source_reference ? <Txt variant="caption" tone="faint">{term.source_reference}</Txt> : null}
        {tools.length ? (
          <View style={{ gap: spacing.sm }}>
            <SectionHeader title="Related tools" />
            <View style={{ flexDirection: 'row', flexWrap: 'wrap', gap: spacing.sm }}>{tools.map((t) => <Chip key={t.key} label={t.name} icon={toolIcon(t.key)} onPress={() => nav.navigate('LegalTool', { key: t.key, name: t.name })} />)}</View>
          </View>
        ) : null}
        {guides.length ? <View style={{ gap: spacing.sm }}><SectionHeader title="Practice guides" />{guides.map((g) => <Card key={g.slug} onPress={() => nav.navigate('LegalGuide', { slug: g.slug })}><Txt variant="label">{g.title}</Txt><Txt variant="caption" tone="muted" numberOfLines={2}>{g.summary}</Txt></Card>)}</View> : null}
        {related.length ? <View style={{ gap: spacing.sm }}><SectionHeader title="Related terms" />{related.map((t) => <TermCard key={t.slug} term={t} onPress={() => nav.push('LegalTerm', { slug: t.slug })} />)}</View> : null}
        <Txt variant="caption" tone="faint">Plain-language explanation for orientation, not legal advice.</Txt>
      </View>
    </Screen>
  );
}

type LibraryPage = { acts: ActRow[]; guides: GuideRow[]; sections: LaravelPage<SectionRow> | null; filters: { q: string | null; category: string | null; act: string | null }; categories: Option<string>[]; recentSections: SectionRow[] };

/** Legal reference library (web Workspace/LegalTools/Library): statutes, section search and practice guides. */
export function LegalLibraryScreen() {
  const nav = useAppNavigation();
  const { spacing } = useTheme();
  const [search, setSearch] = useState('');
  const q = useDebouncedValue(search.trim(), 350);
  const [category, setCategory] = useState<string | null>(null);
  const [pageNo, setPageNo] = useState(1);
  useEffect(() => setPageNo(1), [q, category]);
  const page = useQuery(() => webPage<LibraryPage>(`${LEGAL_TOOLS}/library`, { q: q || undefined, category: category ?? undefined, page: pageNo }), [q, category, pageNo]);
  const sections = usePaged(page.data?.sections, (s) => s.id);
  const d = page.data;

  return (
    <Screen edges={[]} refreshing={page.refreshing} onRefresh={() => { setPageNo(1); void page.refresh(); }}>
      <View style={{ gap: spacing.md }}>
        <Input icon="search" placeholder="e.g. 497, Art. 199, O. 39 R. 1, khula" value={search} onChangeText={setSearch} autoCapitalize="none" />
        <ScrollView horizontal showsHorizontalScrollIndicator={false} contentContainerStyle={{ gap: spacing.sm }}>
          <Chip label="All" selected={!category} onPress={() => setCategory(null)} />
          {d?.categories.map((c) => <Chip key={c.value} label={c.label} selected={category === c.value} onPress={() => setCategory(category === c.value ? null : c.value)} />)}
        </ScrollView>
        {page.loading && !d ? <SkeletonCard /> : page.error || !d ? <ErrorState message={page.error ?? undefined} onRetry={page.reload} /> : (
          <View style={{ gap: spacing.lg }}>
            {d.sections ? (
              <View style={{ gap: spacing.sm }}>
                <SectionHeader title={q ? `Sections matching “${q}”` : 'Statute sections'} />
                {!sections.length ? <EmptyState icon="book-open" title="No sections match" message="Try the bare number (497) or a keyword." /> : sections.map((s) => <SectionCard key={s.id} section={s} onPress={() => s.act && nav.navigate('LegalSection', { act: s.act.slug, id: s.id })} />)}
                {d.sections.current_page < d.sections.last_page ? <Button title="Load more" variant="ghost" loading={page.loading} onPress={() => setPageNo((n) => n + 1)} /> : null}
              </View>
            ) : null}
            {!d.sections && d.recentSections.length ? (
              <View style={{ gap: spacing.sm }}>
                <SectionHeader title="Recently viewed" />
                {d.recentSections.map((s) => <SectionCard key={s.id} section={s} onPress={() => s.act && nav.navigate('LegalSection', { act: s.act.slug, id: s.id })} />)}
              </View>
            ) : null}
            <View style={{ gap: spacing.sm }}>
              <SectionHeader title="Statutes" />
              {!d.acts.length ? <EmptyState icon="book" title="No statutes published yet" message="The Da Barrister legal team publishes statutes after review." /> : d.acts.map((a) => (
                <Card key={a.slug} onPress={() => nav.navigate('LegalAct', { slug: a.slug })}>
                  <Txt variant="label">{a.title}{a.year ? `, ${a.year}` : ''}</Txt>
                  <Txt variant="caption" tone="faint">{[a.short_title, a.category_label, a.jurisdiction_label, a.sections_count !== undefined ? `${a.sections_count} sections` : null].filter(Boolean).join(' · ')}</Txt>
                  {a.description ? <Txt variant="caption" tone="muted" numberOfLines={2} style={{ marginTop: 2 }}>{a.description}</Txt> : null}
                </Card>
              ))}
            </View>
            {!d.sections && d.guides.length ? (
              <View style={{ gap: spacing.sm }}>
                <SectionHeader title="Practice guides" />
                {d.guides.map((g) => <Card key={g.slug} onPress={() => nav.navigate('LegalGuide', { slug: g.slug })}><Txt variant="label">{g.title}</Txt><Txt variant="caption" tone="muted" numberOfLines={2}>{g.summary}</Txt></Card>)}
              </View>
            ) : null}
            <Txt variant="caption" tone="faint">Selected sections with explanations, not the full text. Read the official text before relying on them.</Txt>
          </View>
        )}
      </View>
    </Screen>
  );
}

/** One statute: description, official source and its published sections. */
export function LegalActScreen() {
  const { params } = useRoute<RouteProp<RootStackParamList, 'LegalAct'>>();
  const nav = useAppNavigation();
  const { spacing } = useTheme();
  const page = useQuery(() => webPage<{ act: ActRow; sections: SectionRow[] }>(`${LEGAL_TOOLS}/library/${params.slug}`), [params.slug]);
  useEffect(() => {
    if (page.data) {
      nav.setOptions({ title: page.data.act.short_title ?? 'Statute' });
    }
  }, [page.data, nav]);
  if (page.loading) {
    return <Loading />;
  }
  if (page.error || !page.data) {
    return <Screen><ErrorState message={page.error ?? undefined} onRetry={page.reload} /></Screen>;
  }
  const { act, sections } = page.data;
  return (
    <Screen edges={[]} refreshing={page.refreshing} onRefresh={page.refresh}>
      <View style={{ gap: spacing.lg }}>
        <View style={{ gap: 4 }}>
          <Txt variant="heading">{act.title}{act.year ? `, ${act.year}` : ''}</Txt>
          <Txt variant="caption" tone="faint">{[act.category_label, act.jurisdiction_label].join(' · ')}</Txt>
        </View>
        <ReviewNote reviewedAt={act.reviewed_at} outdated={act.outdated} message="This statute entry is due for review. Check for amendments." />
        {act.description ? <Txt variant="body" tone="muted">{act.description}</Txt> : null}
        {act.source_url ? <Button title="Official text" icon="external-link" variant="secondary" size="sm" onPress={() => void Linking.openURL(act.source_url as string)} /> : null}
        <SectionHeader title="Key sections" />
        {!sections.length ? <EmptyState icon="book-open" title="No sections found" /> : sections.map((s) => <SectionCard key={s.id} section={s} onPress={() => nav.navigate('LegalSection', { act: act.slug, id: s.id })} />)}
      </View>
    </Screen>
  );
}

type SectionPage = {
  act: ActRow;
  section: SectionRow & { heading_ur: string | null; explanation: string; explanation_ur: string | null; case_law: { citation: string; note?: string | null }[]; unverified_case_law: number; keywords: string | null; source_reference: string | null; reviewed_at: string | null; outdated: boolean };
  related: { label: string; id: number | null; heading: string | null }[];
  previous: { id: number; number: string; heading: string } | null;
  next: { id: number; number: string; heading: string } | null;
};

/** One section: simple English and Urdu explanation, verified case law, related sections, previous / next. */
export function LegalSectionScreen() {
  const { params } = useRoute<RouteProp<RootStackParamList, 'LegalSection'>>();
  const nav = useAppNavigation();
  const { c, spacing } = useTheme();
  const page = useQuery(() => webPage<SectionPage>(`${LEGAL_TOOLS}/library/${params.act}/sections/${params.id}`), [params.act, params.id]);
  useEffect(() => {
    if (page.data) {
      nav.setOptions({ title: `${page.data.act.short_title ?? ''} ${page.data.section.number}`.trim() });
    }
  }, [page.data, nav]);
  if (page.loading) {
    return <Loading />;
  }
  if (page.error || !page.data) {
    return <Screen><ErrorState message={page.error ?? undefined} onRetry={page.reload} /></Screen>;
  }
  const { act, section, related, previous, next } = page.data;
  const go = (id: number) => nav.replace('LegalSection', { act: act.slug, id });

  return (
    <Screen edges={[]} refreshing={page.refreshing} onRefresh={page.refresh}>
      <View style={{ gap: spacing.lg }}>
        <View style={{ gap: 4 }}>
          <Pressable onPress={() => nav.navigate('LegalAct', { slug: act.slug })}><Txt variant="caption" tone="accent">{`${act.title}${act.year ? `, ${act.year}` : ''}`}</Txt></Pressable>
          <Txt variant="heading">{`${section.number}. ${section.heading}`}</Txt>
          {section.heading_ur ? <Txt variant="subtitle" tone="muted" style={rtl}>{section.heading_ur}</Txt> : null}
        </View>
        <ReviewNote reviewedAt={section.reviewed_at} outdated={section.outdated} message="This explanation is due for review. Check the section for recent amendments." />
        <Card>
          <Txt variant="label" style={{ marginBottom: spacing.sm }}>In simple English</Txt>
          <Txt variant="body">{section.explanation}</Txt>
        </Card>
        <Card>
          <Txt variant="label" style={{ marginBottom: spacing.sm }}>اردو وضاحت</Txt>
          {section.explanation_ur ? <Txt variant="body" style={rtl}>{section.explanation_ur}</Txt> : <Txt variant="caption" tone="faint">Urdu explanation not written yet.</Txt>}
        </Card>
        {section.case_law.length ? (
          <Card>
            <Txt variant="label" style={{ marginBottom: spacing.sm }}>Case law</Txt>
            {section.case_law.map((cl, i) => (
              <View key={i} style={{ paddingVertical: 4 }}>
                <Txt variant="caption" weight="600">{cl.citation}</Txt>
                {cl.note ? <Txt variant="caption" tone="muted">{cl.note}</Txt> : null}
              </View>
            ))}
          </Card>
        ) : null}
        {related.length ? (
          <View style={{ gap: spacing.sm }}>
            <SectionHeader title="Related sections" />
            <View style={{ flexDirection: 'row', flexWrap: 'wrap', gap: spacing.sm }}>
              {related.map((r) => <Chip key={r.label} label={r.heading ? `${r.label} · ${r.heading}` : r.label} onPress={r.id ? () => nav.push('LegalSection', { act: act.slug, id: r.id as number }) : undefined} />)}
            </View>
          </View>
        ) : null}
        {section.keywords ? <Txt variant="caption" tone="faint">{`Keywords: ${section.keywords}`}</Txt> : null}
        <View style={{ flexDirection: 'row', gap: spacing.sm }}>
          {previous ? <Pressable onPress={() => go(previous.id)} style={{ flex: 1, padding: spacing.md, borderRadius: 12, borderWidth: 1, borderColor: c.border }}><Txt variant="caption" tone="faint">← Previous</Txt><Txt variant="label" numberOfLines={1}>{`${previous.number}. ${previous.heading}`}</Txt></Pressable> : <View style={{ flex: 1 }} />}
          {next ? <Pressable onPress={() => go(next.id)} style={{ flex: 1, padding: spacing.md, borderRadius: 12, borderWidth: 1, borderColor: c.border, alignItems: 'flex-end' }}><Txt variant="caption" tone="faint">Next →</Txt><Txt variant="label" numberOfLines={1}>{`${next.number}. ${next.heading}`}</Txt></Pressable> : <View style={{ flex: 1 }} />}
        </View>
        {act.source_url ? <Button title="Official text" icon="external-link" variant="ghost" size="sm" onPress={() => void Linking.openURL(act.source_url as string)} /> : null}
        <Txt variant="caption" tone="faint">Summary for orientation; read the official text before relying on it.</Txt>
      </View>
    </Screen>
  );
}

type GuidePage = {
  guide: GuideRow & { icon: string | null; title_ur: string | null; summary_ur: string | null; sections: { heading: string; heading_ur?: string | null; body: string; body_ur?: string | null }[]; faqs: { q: string; q_ur?: string | null; a: string; a_ur?: string | null }[] | null; references: { label: string; act: string | null; section_id: number | null }[] | null; reviewed_at: string | null; outdated: boolean };
  tools: ToolSummary[];
  others: { slug: string; title: string; icon: string | null }[];
};

/** Practice guide (Haq Mehr, Talaq, Khula, custody …) in English or Urdu, with FAQs, references and tools. */
export function LegalGuideScreen() {
  const { params } = useRoute<RouteProp<RootStackParamList, 'LegalGuide'>>();
  const nav = useAppNavigation();
  const { c, spacing } = useTheme();
  const page = useQuery(() => webPage<GuidePage>(`${LEGAL_TOOLS}/guides/${params.slug}`), [params.slug]);
  const [lang, setLang] = useState<'en' | 'ur'>('en');
  const [open, setOpen] = useState<number | null>(null);
  if (page.loading) {
    return <Loading />;
  }
  if (page.error || !page.data) {
    return <Screen><ErrorState message={page.error ?? undefined} onRetry={page.reload} /></Screen>;
  }
  const { guide, tools, others } = page.data;
  const ur = lang === 'ur';
  const pick = (en: string, u?: string | null) => (ur && u ? u : en);
  const style = ur ? rtl : undefined;

  return (
    <Screen edges={[]} refreshing={page.refreshing} onRefresh={page.refresh}>
      <View style={{ gap: spacing.lg }}>
        <SegmentedControl options={[{ value: 'en', label: 'English' }, { value: 'ur', label: 'اردو' }]} value={lang} onChange={setLang} />
        <View style={{ gap: 4 }}>
          <Txt variant="title" style={style}>{pick(guide.title, guide.title_ur)}</Txt>
          <Txt variant="body" tone="muted" style={style}>{pick(guide.summary, guide.summary_ur)}</Txt>
        </View>
        <ReviewNote reviewedAt={guide.reviewed_at} outdated={guide.outdated} message="This guide is due for review. Check it against the current law." />
        {guide.sections.map((s, i) => (
          <Card key={i}>
            <Txt variant="subtitle" style={[style, { marginBottom: spacing.sm }]}>{pick(s.heading, s.heading_ur)}</Txt>
            {pick(s.body, s.body_ur).split(/\n{2,}/).map((p, k) => <Txt key={k} variant="body" style={[style, { marginTop: k ? spacing.sm : 0 }]}>{p}</Txt>)}
          </Card>
        ))}
        {guide.faqs?.length ? (
          <View style={{ gap: spacing.sm }}>
            <SectionHeader title={ur ? 'عام سوالات' : 'Questions'} />
            {guide.faqs.map((f, i) => (
              <Pressable key={i} onPress={() => setOpen(open === i ? null : i)} style={{ padding: spacing.md, borderRadius: 12, borderWidth: 1, borderColor: c.border, backgroundColor: c.surface, gap: 6 }}>
                <View style={{ flexDirection: ur ? 'row-reverse' : 'row', alignItems: 'center', gap: spacing.sm }}>
                  <Txt variant="label" style={[{ flex: 1 }, style]}>{pick(f.q, f.q_ur)}</Txt>
                  <Feather name={open === i ? 'chevron-up' : 'chevron-down'} size={16} color={c.textFaint} />
                </View>
                {open === i ? <Txt variant="body" tone="muted" style={style}>{pick(f.a, f.a_ur)}</Txt> : null}
              </Pressable>
            ))}
          </View>
        ) : null}
        {guide.references?.length ? (
          <Card>
            <Txt variant="label" style={{ marginBottom: spacing.sm }}>Legal references</Txt>
            {guide.references.map((r, i) => (
              <Pressable key={i} disabled={!(r.act && r.section_id)} onPress={() => r.act && r.section_id && nav.navigate('LegalSection', { act: r.act, id: r.section_id })} style={{ paddingVertical: 4 }}>
                <Txt variant="caption" tone={r.act && r.section_id ? 'accent' : 'default'}>{r.label}</Txt>
              </Pressable>
            ))}
          </Card>
        ) : null}
        {tools.length ? (
          <View style={{ gap: spacing.sm }}>
            <SectionHeader title="Related tools" />
            <View style={{ flexDirection: 'row', flexWrap: 'wrap', gap: spacing.sm }}>{tools.map((t) => <Chip key={t.key} label={t.name} icon={toolIcon(t.key)} onPress={() => nav.navigate('LegalTool', { key: t.key, name: t.name })} />)}</View>
          </View>
        ) : null}
        {others.length ? (
          <View style={{ gap: spacing.sm }}>
            <SectionHeader title="Other guides" />
            <View style={{ flexDirection: 'row', flexWrap: 'wrap', gap: spacing.sm }}>{others.map((o) => <Chip key={o.slug} label={o.title} onPress={() => nav.replace('LegalGuide', { slug: o.slug })} />)}</View>
          </View>
        ) : null}
        <Txt variant="caption" tone="faint">General information, not legal advice. Every case turns on its facts; check the current law and consult a lawyer.</Txt>
      </View>
    </Screen>
  );
}
