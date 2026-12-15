import { Link, router, useForm } from '@inertiajs/react';
import { Plus } from 'lucide-react';
import { useState } from 'react';
import { type NotificationTestInfo, NotificationTestPanel } from '@/Components/domain/NotificationTestPanel';
import { Alert, Badge, Button, Card, CardHeader, Input, Modal, PageHeader, Pagination, Select, StatusBadge, Textarea } from '@/Components/ui';
import AppLayout from '@/Layouts/AppLayout';
import { formatDateTime } from '@/lib/format';
import { useLocale, useT } from '@/lib/i18n';
import type { Paginated } from '@/types';

type Template = { id: number; key: string; name: string; language: string; body_preview: string; variable_count: number; header_type: string; status: string };

export default function Notifications({ templates, deliveries, configured, enabled, displayName, settingsUrl, filters, totals, notificationTest }: { notificationTest: NotificationTestInfo; totals: { channel: string; status: string; total: number }[]; templates: Template[]; deliveries: Paginated<any>; configured: boolean; enabled: boolean; displayName: string; settingsUrl: string; filters: Record<string, string> }) {
    const t = useT();
    const { locale } = useLocale();
    const [editing, setEditing] = useState<Template | null | undefined>(undefined);
    return (
        <AppLayout title={t('Notifications')} area="admin" wide>
            <PageHeader title={t('WhatsApp & notification delivery')} actions={<Badge tone={configured ? 'green' : 'amber'}>{configured ? t('Sending as :name', { name: displayName }) : t('Not configured')}</Badge>} />
            {!configured && <Alert tone="warning" className="mb-5" title={t('WhatsApp Business API not configured')}>{t('Save your access token and phone number ID in platform settings. Until then, WhatsApp deliveries are recorded as “skipped” — never as sent.')} <Link href={settingsUrl} className="font-medium underline">{t('Open WhatsApp settings')}</Link></Alert>}
            {configured && !enabled && <Alert tone="warning" className="mb-5">{t('WhatsApp alerts are turned off. Deliveries will be skipped until you enable them.')} <Link href={settingsUrl} className="font-medium underline">{t('Open WhatsApp settings')}</Link></Alert>}
            <div className="grid gap-6 xl:grid-cols-2">
                <Card>
                    <CardHeader title={t('Message templates')} description={t('Each must be approved in Meta Business Manager before marking it approved here.')} actions={<Button size="sm" icon={<Plus className="size-4" />} onClick={() => setEditing(null)}>{t('Add')}</Button>} />
                    <ul className="divide-y divide-navy-100 dark:divide-navy-800">{templates.map((tp) => <li key={tp.id}><button type="button" onClick={() => setEditing(tp)} className="w-full space-y-1 px-5 py-3 text-start text-sm hover:bg-navy-50 dark:hover:bg-navy-800"><p className="flex items-center justify-between gap-2"><span className="font-medium">{tp.key} <Badge>{tp.language}</Badge></span><StatusBadge value={tp.status === 'approved' ? 'approved' : tp.status} label={tp.status} /></p><p className="ltr-nums text-xs text-navy-500">{tp.name}{tp.header_type === 'document' && <> · {t('PDF header')}</>}</p><p className="text-xs" dir={tp.language === 'ur' ? 'rtl' : undefined}>{tp.body_preview}</p></button></li>)}</ul>
                </Card>
                <Card>
                    <CardHeader
                        title={t('Delivery log')}
                        description={t('Email and WhatsApp. Sent, failed and skipped deliveries are kept here; duplicates are prevented per message and recipient.')}
                    />
                    <div className="flex flex-wrap gap-2 border-b border-navy-100 px-5 py-3 dark:border-navy-800">
                        <Select aria-label={t('Channel')} wrapperClassName="w-32" value={filters.channel ?? ''} onChange={(e) => router.get(route('admin.notifications.index'), { ...filters, channel: e.target.value || undefined }, { preserveState: true, preserveScroll: true })} options={[{ value: 'email', label: t('Email') }, { value: 'whatsapp', label: 'WhatsApp' }]} placeholder={t('All channels')} />
                        <Select aria-label={t('Status')} wrapperClassName="w-32" value={filters.status ?? ''} onChange={(e) => router.get(route('admin.notifications.index'), { ...filters, status: e.target.value || undefined }, { preserveState: true, preserveScroll: true })} options={['queued', 'sent', 'delivered', 'read', 'failed', 'skipped'].map((s) => ({ value: s, label: t(s.charAt(0).toUpperCase() + s.slice(1)) }))} placeholder={t('All statuses')} />
                        <input defaultValue={filters.event ?? ''} placeholder={t('Event, e.g. appointment')} aria-label={t('Event')} onKeyDown={(e) => e.key === 'Enter' && router.get(route('admin.notifications.index'), { ...filters, event: (e.target as HTMLInputElement).value || undefined }, { preserveState: true })} className="h-10 rounded-lg border-0 px-3 text-sm ring-1 ring-navy-400 dark:bg-navy-900" />
                        <span className="ms-auto flex flex-wrap items-center gap-2 text-xs text-navy-500">
                            {totals.filter((x) => ['sent', 'failed', 'skipped'].includes(x.status)).map((x) => <span key={x.channel + x.status} className="tabular-nums">{x.channel === 'email' ? t('Email') : 'WhatsApp'} {t(x.status.charAt(0).toUpperCase() + x.status.slice(1)).toLowerCase()}: <strong>{x.total}</strong></span>)}
                        </span>
                    </div>
                    <div className="overflow-x-auto"><table className="min-w-full text-xs"><tbody className="divide-y divide-navy-100 dark:divide-navy-800">{deliveries.data.map((d) => <tr key={d.id} className="align-top"><td className="px-4 py-2 whitespace-nowrap">{formatDateTime(d.created_at, locale)}</td><td className="px-2 py-2">{d.channel}<br />{d.event}</td><td className="ltr-nums px-2 py-2">{d.recipient}</td><td className="px-2 py-2"><StatusBadge value={d.status} label={d.status} />{d.error && <p className="mt-1 text-red-600">{d.error}</p>}</td><td className="px-4 py-2">{d.attempts}</td></tr>)}</tbody></table></div>
                    <Pagination meta={deliveries} />
                </Card>
            </div>
            <div className="mt-6"><NotificationTestPanel info={notificationTest} /></div>
            {editing !== undefined && <TemplateDialog key={editing?.id ?? 'new'} template={editing} onClose={() => setEditing(undefined)} />}
        </AppLayout>
    );
}

function TemplateDialog({ template, onClose }: { template: Template | null; onClose: () => void }) {
    const t = useT();
    const form = useForm({ key: template?.key ?? '', name: template?.name ?? '', language: template?.language ?? 'en', body_preview: template?.body_preview ?? '', variable_count: String(template?.variable_count ?? 0), header_type: template?.header_type ?? 'none', status: template?.status ?? 'pending' });
    const save = () => (template ? form.put(route('admin.whatsapp-templates.update', template.id), { onSuccess: onClose }) : form.post(route('admin.whatsapp-templates.store'), { onSuccess: onClose }));
    return (
        <Modal open onClose={onClose} title={t('WhatsApp template')} footer={<><Button variant="secondary" onClick={onClose}>{t('Cancel')}</Button><Button loading={form.processing} onClick={save}>{t('Save')}</Button></>}>
            <div className="grid gap-4 sm:grid-cols-2">
                <Input label={t('Event key')} value={form.data.key} onChange={(e) => form.setData('key', e.target.value)} error={form.errors.key} />
                <Input label={t('Meta template name')} value={form.data.name} onChange={(e) => form.setData('name', e.target.value)} error={form.errors.name} />
                <Select label={t('Language')} value={form.data.language} onChange={(e) => form.setData('language', e.target.value)} options={[{ value: 'en', label: 'English' }, { value: 'ur', label: 'اردو' }]} />
                <Input label={t('Variables')} type="number" min={0} max={10} value={form.data.variable_count} onChange={(e) => form.setData('variable_count', e.target.value)} />
                <Textarea wrapperClassName="sm:col-span-2" label={t('Body preview')} value={form.data.body_preview} onChange={(e) => form.setData('body_preview', e.target.value)} error={form.errors.body_preview} />
                <Select label={t('Status')} value={form.data.status} onChange={(e) => form.setData('status', e.target.value)} options={['pending', 'approved', 'rejected', 'disabled'].map((s) => ({ value: s, label: s }))} />
                <Select
                    label={t('PDF attachment (Meta header)')}
                    value={form.data.header_type}
                    onChange={(e) => form.setData('header_type', e.target.value)}
                    error={form.errors.header_type}
                    options={[{ value: 'none', label: t('No header') }, { value: 'document', label: t('Document header (PDF)') }]}
                    hint={t('Meta: choose “Document header” only if the template was approved in Meta with a DOCUMENT header; the case file, slip or cause list PDF is then sent with it. Green-API always sends the PDF.')}
                />
            </div>
        </Modal>
    );
}
