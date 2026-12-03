import { useRoute, type RouteProp } from '@react-navigation/native';
import { useEffect } from 'react';
import { View } from 'react-native';

import { webPage, webPost, webPut, type Option } from '@/api';
import { Card, DateField, EmptyState, ErrorState, FormScreen, Input, Loading, Picker, Screen, SectionHeader, SwitchRow, todayIso, Txt, useForm } from '@/components';
import { useQuery } from '@/hooks/useQuery';
import { useAppNavigation, type RootStackParamList } from '@/navigation/types';
import { useTheme } from '@/theme';

type Ref = Option<number> & { court_id?: number | null; province_id?: number | null; district_id?: number | null };
type CaseOptions = { types: Option[]; statuses: Option[]; priorities: Option[]; partyRoles?: Option[]; courts: Option<number>[]; judges?: Ref[]; specializations: Option<number>[]; provinces?: Ref[]; districts?: Ref[]; tehsils?: Ref[]; clients: Option<number>[]; lawyers?: Option<number>[] };
type CasePage = { legalCase: Record<string, any> | null; options: CaseOptions };
type Party = { role: string; name: string; father_name: string | null; address: string | null; counsel_name: string | null; is_our_side: boolean };

/** Same lists as the web form (Cases/Form.tsx). */
const JURISDICTIONS: Option[] = [{ value: 'original', label: 'Original' }, { value: 'appellate', label: 'Appellate' }, { value: 'revisional', label: 'Revisional' }, { value: 'writ', label: 'Writ' }, { value: 'execution', label: 'Execution' }];
const BAIL: Option[] = [
  { value: 'not_applicable', label: 'Not applicable' }, { value: 'not_applied', label: 'Not applied' }, { value: 'applied', label: 'Applied' },
  { value: 'pre_arrest_granted', label: 'Pre-arrest bail granted' }, { value: 'post_arrest_granted', label: 'Post-arrest bail granted' }, { value: 'refused', label: 'Refused' }, { value: 'cancelled', label: 'Cancelled' },
];
const FEE_TYPES: Option[] = [{ value: 'fixed', label: 'Fixed' }, { value: 'installments', label: 'Installments' }, { value: 'per_hearing', label: 'Per hearing' }, { value: 'retainer', label: 'Retainer' }];
/** Optional fields the web sends as null when empty (CaseRequest rejects ''). */
const NULLABLE = ['specialization_id', 'court_id', 'province_id', 'district_id', 'tehsil_id', 'judge_id', 'professional_fee', 'filing_date', 'fir_date', 'fee_type', 'jurisdiction', 'bail_status'];

/** New / edit case — the web's case form (CaseRequest): same fields, rules and messages. */
export function CaseFormScreen() {
  const { params } = useRoute<RouteProp<RootStackParamList, 'CaseForm'>>();
  const nav = useAppNavigation();
  const { spacing } = useTheme();
  const id = params?.id;
  const q = useQuery(() => webPage<CasePage>(id ? `/workspace/cases/${id}/edit` : '/workspace/cases/create'), [id]);
  const f = useForm<Record<string, any>>({
    title: '', case_type: 'civil', status: 'filed', priority: 'normal', client_ids: params?.clientId ? [params.clientId] : [], specialization_id: null, case_number: '', filing_date: '', stage: '', description: '',
    court_id: null, judge_id: null, judge_name: '', courtroom: '', jurisdiction: null, province_id: null, district_id: null, tehsil_id: null,
    fir_number: '', police_station: '', fir_date: '', legal_sections: '', bail_status: null, investigation_notes: '',
    parties: [] as Party[], lawyer_ids: [] as number[], lead_lawyer_id: null,
    professional_fee: '', fee_type: null, share_with_client: true, client_summary: '', strategy_notes: '',
  });

  useEffect(() => {
    const c = q.data?.legalCase;
    if (c) {
      f.setValues((v) => ({
        ...v,
        ...Object.fromEntries(Object.entries(c).filter(([k]) => k in v).map(([k, x]) => [k, x ?? (typeof v[k] === 'string' ? '' : x)])),
        professional_fee: c.professional_fee != null ? String(Number(c.professional_fee)) : '',
        client_ids: c.client_ids ?? c.clients?.map((x: { id: number }) => x.id) ?? v.client_ids,
        parties: (c.parties ?? []) as Party[],
      }));
    }
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, [q.data]);

  if (q.loading) {
    return <Loading />;
  }
  if (q.error || !q.data) {
    return <Screen><ErrorState message={q.error ?? undefined} onRetry={q.reload} /></Screen>;
  }
  const o = q.data.options;
  const v = f.values;
  const e = f.errors;
  const today = todayIso();
  const criminal = v.case_type === 'criminal';
  const judges = v.court_id ? (o.judges ?? []).filter((j) => j.court_id === v.court_id) : [];
  const districts = (o.districts ?? []).filter((d) => !v.province_id || d.province_id === v.province_id);
  const tehsils = (o.tehsils ?? []).filter((t) => !v.district_id || t.district_id === v.district_id);
  const lawyers = o.lawyers ?? [];
  const parties = v.parties as Party[];
  const setParty = (index: number, patch: Partial<Party>) => f.set('parties', parties.map((p, i) => (i === index ? { ...p, ...patch } : p)));

  /** The web form's transform: empty optional fields as null; a case team only when lawyers were picked (new cases). */
  const payload = (values: Record<string, any>) => {
    const data: Record<string, any> = { ...values };
    NULLABLE.forEach((k) => { if (data[k] === '' || data[k] === undefined) data[k] = null; });
    if (id || !(data.lawyer_ids as number[]).length) {
      delete data.lawyer_ids;
      delete data.lead_lawyer_id;
    } else {
      data.lead_lawyer_id = data.lead_lawyer_id ?? data.lawyer_ids[0];
    }
    return data;
  };

  return (
    <FormScreen submitLabel={id ? 'Save case' : 'Create case'} busy={f.busy} message={f.message} onSubmit={() => void f.submit(
      (values) => (id ? webPut(`/workspace/cases/${id}`, payload(values)) : webPost('/workspace/cases', payload(values))),
      (r) => { const caseId = Number(r.params?.case ?? id); nav.goBack(); if (!id && caseId) { nav.navigate('CaseDetail', { id: caseId }); } },
    )}>
      <SectionHeader title="Case details" />
      <Input label="Case title *" value={v.title} onChangeText={(t) => f.set('title', t)} error={e.title} placeholder="e.g. Muhammad Ali v. The State" />
      {!id ? <Picker label="Clients" required multiple value={v.client_ids} options={o.clients} onChange={(x) => f.set('client_ids', x)} error={e.client_ids} /> : null}
      <Input label="Court case number" value={v.case_number ?? ''} onChangeText={(t) => f.set('case_number', t)} error={e.case_number} placeholder="e.g. 1234/2026" />
      <Picker label="Case type" required value={v.case_type} options={o.types} onChange={(x) => f.set('case_type', x)} error={e.case_type} />
      <Picker label="Practice area" value={v.specialization_id} options={o.specializations} onChange={(x) => f.set('specialization_id', x)} error={e.specialization_id} />
      <Picker label="Status" required value={v.status} options={o.statuses} onChange={(x) => f.set('status', x)} error={e.status} />
      <Input label="Stage" value={v.stage ?? ''} onChangeText={(t) => f.set('stage', t)} error={e.stage} placeholder="e.g. Framing of issues" />
      <Picker label="Priority" required value={v.priority} options={o.priorities} onChange={(x) => f.set('priority', x)} error={e.priority} />
      <DateField label="Filing date" value={v.filing_date} onChange={(t) => f.set('filing_date', t)} error={e.filing_date} quick={false} max={today} />
      <Input label="Description" value={v.description ?? ''} onChangeText={(t) => f.set('description', t)} error={e.description} multiline style={{ minHeight: 90, textAlignVertical: 'top' }} />

      <SectionHeader title="Court & jurisdiction" />
      <Picker label="Court" value={v.court_id} options={o.courts} onChange={(x) => f.setValues((s) => ({ ...s, court_id: x, judge_id: null }))} error={e.court_id} placeholder="Select court" />
      {judges.length ? (
        <Picker label="Judge" value={v.judge_id} options={judges} onChange={(x) => f.set('judge_id', x)} error={e.judge_id} placeholder="Select judge" />
      ) : (
        <Input label="Judge" value={v.judge_name ?? ''} onChangeText={(t) => f.set('judge_name', t)} error={e.judge_name} />
      )}
      <Input label="Courtroom" value={v.courtroom ?? ''} onChangeText={(t) => f.set('courtroom', t)} error={e.courtroom} />
      <Picker label="Jurisdiction" value={v.jurisdiction} options={JURISDICTIONS} onChange={(x) => f.set('jurisdiction', x)} error={e.jurisdiction} />
      <Picker label="Province" value={v.province_id} options={o.provinces ?? []} onChange={(x) => f.setValues((s) => ({ ...s, province_id: x, district_id: null, tehsil_id: null }))} error={e.province_id} />
      <Picker label="District" value={v.district_id} options={districts} onChange={(x) => f.setValues((s) => ({ ...s, district_id: x, tehsil_id: null }))} error={e.district_id} />
      <Picker label="Tehsil" value={v.tehsil_id} options={tehsils} onChange={(x) => f.set('tehsil_id', x)} error={e.tehsil_id} emptyText={v.district_id ? 'No tehsils listed for this district.' : 'Select a district first.'} />

      {criminal ? (
        <>
          <SectionHeader title="FIR & criminal details" />
          <Input label="FIR number" value={v.fir_number ?? ''} onChangeText={(t) => f.set('fir_number', t)} error={e.fir_number} />
          <Input label="Police station" value={v.police_station ?? ''} onChangeText={(t) => f.set('police_station', t)} error={e.police_station} />
          <DateField label="FIR date" value={v.fir_date} onChange={(t) => f.set('fir_date', t)} error={e.fir_date} quick={false} max={today} />
          <Input label="Sections" value={v.legal_sections ?? ''} onChangeText={(t) => f.set('legal_sections', t)} error={e.legal_sections} placeholder="e.g. 302, 34 PPC" />
          <Picker label="Bail status" value={v.bail_status} options={BAIL} onChange={(x) => f.set('bail_status', x)} error={e.bail_status} />
          <Input label="Investigation notes" hint="Encrypted. Internal only." value={v.investigation_notes ?? ''} onChangeText={(t) => f.set('investigation_notes', t)} error={e.investigation_notes} multiline style={{ minHeight: 70, textAlignVertical: 'top' }} />
        </>
      ) : null}

      <SectionHeader title="Parties" actionLabel="Add party" onAction={() => f.set('parties', [...parties, { role: 'plaintiff', name: '', father_name: '', address: '', counsel_name: '', is_our_side: parties.length === 0 }])} />
      {parties.length === 0 ? <EmptyState icon="users" title="No parties" message="Add plaintiffs, defendants, applicants or respondents." /> : parties.map((p, i) => (
        <Card key={`party${i}`} style={{ gap: spacing.sm }}>
          <Picker label="Role" required value={p.role} options={o.partyRoles ?? []} onChange={(x) => setParty(i, { role: x })} error={e[`parties.${i}.role`]} />
          <Input label="Name *" value={p.name} onChangeText={(t) => setParty(i, { name: t })} error={e[`parties.${i}.name`]} />
          <Input label="Father / husband" value={p.father_name ?? ''} onChangeText={(t) => setParty(i, { father_name: t })} />
          <Input label="Counsel" value={p.counsel_name ?? ''} onChangeText={(t) => setParty(i, { counsel_name: t })} />
          <SwitchRow label="Our side" value={!!p.is_our_side} onChange={(x) => setParty(i, { is_our_side: x })} />
          <Txt variant="label" tone="danger" onPress={() => f.set('parties', parties.filter((_, n) => n !== i))}>Remove</Txt>
        </Card>
      ))}

      {!id && lawyers.length > 1 ? (
        <>
          <SectionHeader title="Case team" />
          <Picker label="Lawyers" multiple value={v.lawyer_ids} options={lawyers} onChange={(x: number[]) => f.setValues((s) => ({ ...s, lawyer_ids: x, lead_lawyer_id: x.includes(s.lead_lawyer_id) ? s.lead_lawyer_id : null }))} error={e.lawyer_ids} hint="Leave empty to assign yourself." />
          {(v.lawyer_ids as number[]).length ? <Picker label="Lead lawyer" value={v.lead_lawyer_id ?? (v.lawyer_ids as number[])[0]} options={lawyers.filter((l) => (v.lawyer_ids as number[]).includes(l.value))} onChange={(x) => f.set('lead_lawyer_id', x)} error={e.lead_lawyer_id} required /> : null}
        </>
      ) : null}

      <SectionHeader title="Fees & client sharing" />
      <View style={{ flexDirection: 'row', gap: spacing.sm }}>
        <View style={{ flex: 1 }}><Input label="Professional fee (PKR)" value={v.professional_fee ?? ''} onChangeText={(t) => f.set('professional_fee', t.replace(/[^\d.]/g, ''))} error={e.professional_fee} keyboardType="decimal-pad" /></View>
        <View style={{ flex: 1 }}><Picker label="Fee arrangement" value={v.fee_type} options={FEE_TYPES} onChange={(x) => f.set('fee_type', x)} error={e.fee_type} /></View>
      </View>
      <SwitchRow label="Share case progress with the client" hint="The client sees this case, shared hearings and documents in their portal." value={!!v.share_with_client} onChange={(x) => f.set('share_with_client', x)} />
      <Input label="Progress summary for the client" hint="Visible in the client portal." value={v.client_summary ?? ''} onChangeText={(t) => f.set('client_summary', t)} error={e.client_summary} multiline style={{ minHeight: 70, textAlignVertical: 'top' }} />
      <Input label="Strategy notes" hint="Encrypted. Never visible to clients." value={v.strategy_notes ?? ''} onChangeText={(t) => f.set('strategy_notes', t)} error={e.strategy_notes} multiline style={{ minHeight: 70, textAlignVertical: 'top' }} />
    </FormScreen>
  );
}
