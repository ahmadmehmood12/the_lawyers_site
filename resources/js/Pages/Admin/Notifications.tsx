import { Link, router } from '@inertiajs/react';
import { Copy, Pencil, Plus, Trash2 } from 'lucide-react';
import { useState } from 'react';
import { type NotificationTestInfo, NotificationTestPanel } from '@/Components/domain/NotificationTestPanel';
import { Alert, Badge, Button, Card, CardHeader, type Column, ConfirmAction, DataTable, LinkButton, Modal, PageHeader, Pagination, Select, StatusBadge, Tabs } from '@/Components/ui';
import AppLayout from '@/Layouts/AppLayout';
import { formatDateTime } from '@/lib/format';
import { useLocale, useT } from '@/lib/i18n';
import type { Paginated } from '@/types';

type Channel = 'email' | 'whatsapp' | 'push' | 'in_app';
type Tab = Channel | 'log' | 'test';

type Row = {
    id: string;
    key: string;
    language: string;
    label: string;
    group: string;
    description: string | null;
    status: string;
    template: { id: number; name: string | null; summary: string; is_active: boolean; updated_at: string | null; updated_by: string | null; header_type: string | null } | null;
};

type EventOption = { value: string; label: string; group: string };

type Delivery = { id: number; channel: string; event: string; recipient: string; template: string | null; status: string; attempts: number; error: string | null; created_at: string };

type Props = {
    tab: Tab;
    filters: Record<string, string>;
    templates: Paginated<Row> | null;
    groups: string[];
    events: EventOption[];
    counts: Record<Channel, number>;
    deliveries: Paginated<Delivery> | null;
    totals: { channel: string; status: string; total: number }[];
    notificationTest: NotificationTestInfo | null;
    whatsapp: { configured: boolean; enabled: boolean; provider: string; provider_key: string; display_name: string; settings_url: string };
};

const channels: Channel[] = ['email', 'whatsapp', 'push', 'in_app'];

/**
 * Admin, Notifications: email, WhatsApp, push and in-app templates in one consistent table each,
 * plus the delivery log and test sends. docs/Features/Notification-Templates.md
 */
export default function Notifications({ tab, filters, templates, groups, events, counts, deliveries, totals, notificationTest, whatsapp }: Props) {
    const t = useT();
    const { locale } = useLocale();
    const [duplicating, setDuplicating] = useState<Row | null>(null);
    const channelLabel: Record<Channel, string> = { email: t('Email'), whatsapp: 'WhatsApp', push: t('Push'), in_app: t('In-app') };
    const tabHref = (key: Tab) => route('admin.notifications.index', { tab: key });
    const isChannel = channels.includes(tab as Channel);
    const channel = tab as Channel;

    const statusLabel: Record<string, string> = {
        built_in: t('Built-in wording'), missing: t('Not set up'), draft: t('Draft'), published: t('Published'),
        pending: t('Pending approval'), approved: t('Approved'), rejected: t('Rejected'), disabled: t('Disabled'),
    };
    const statusOptions = channel === 'whatsapp' ? ['missing', 'pending', 'approved', 'rejected', 'disabled'] : ['built_in', 'draft', 'published'];

    function setFilter(name: string, value: string) {
        router.get(route('admin.notifications.index'), { ...filters, tab, [name]: value || undefined, page: undefined }, { preserveState: true, preserveScroll: true, replace: true });
    }

    function setStatus(row: Row, data: Record<string, string | boolean>) {
        if (!row.template) return;
        router.patch(route('admin.notification-templates.status', [channel, row.template.id]), data, { preserveScroll: true });
    }

    const columns: Column<Row>[] = [
        {
            key: 'event',
            label: t('Event'),
            render: (row) => (
                <div className="min-w-48">
                    <p className="font-medium text-navy-900 dark:text-white">{row.label}</p>
                    <p className="text-xs text-navy-500"><code dir="ltr">{row.key}</code> · {row.group}</p>
                    {row.description && <p className="mt-0.5 max-w-sm text-xs text-navy-400">{row.description}</p>}
                </div>
            ),
        },
        { key: 'language', label: t('Language'), render: (row) => <Badge>{row.language === 'ur' ? 'اردو' : 'English'}</Badge> },
        {
            key: 'template',
            label: channel === 'email' ? t('Name / subject') : channel === 'whatsapp' ? t('Meta name / message') : t('Title / message'),
            hideOnMobile: true,
            render: (row) => row.template ? (
                <div className="max-w-md">
                    {row.template.name && <p className="ltr-nums text-xs font-medium text-navy-700 dark:text-navy-200">{row.template.name}{row.template.header_type === 'document' && <> · {t('PDF header')}</>}</p>}
                    <p className="line-clamp-2 text-xs text-navy-500" dir={row.language === 'ur' ? 'rtl' : undefined}>{row.template.summary}</p>
                </div>
            ) : <span className="text-xs text-navy-400">{channel === 'whatsapp' ? t('No template: WhatsApp is skipped for this event.') : t('Uses the built-in wording.')}</span>,
        },
        { key: 'status', label: t('Status'), render: (row) => <StatusBadge value={row.status === 'built_in' ? 'normal' : row.status === 'missing' ? 'expired' : row.status} label={statusLabel[row.status] ?? row.status} /> },
        {
            key: 'active',
            label: t('Active'),
            render: (row) => row.template ? (
                <label className="inline-flex cursor-pointer items-center gap-2 text-xs">
                    <input type="checkbox" className="size-4 accent-navy-900 dark:accent-gold-500" checked={row.template.is_active} onChange={(e) => setStatus(row, { is_active: e.target.checked })} aria-label={t('Active')} />
                    {row.template.is_active ? t('On') : t('Off')}
                </label>
            ) : <span className="text-xs text-navy-400">—</span>,
        },
        {
            key: 'updated',
            label: t('Last updated'),
            hideOnMobile: true,
            render: (row) => row.template?.updated_at ? (
                <div className="text-xs whitespace-nowrap text-navy-500">{formatDateTime(row.template.updated_at, locale)}{row.template.updated_by && <><br />{row.template.updated_by}</>}</div>
            ) : <span className="text-xs text-navy-400">—</span>,
        },
        {
            key: 'actions',
            label: <span className="sr-only">{t('Actions')}</span>,
            className: 'text-end',
            render: (row) => (
                <div className="flex items-center justify-end gap-1 whitespace-nowrap">
                    {row.template && channel !== 'whatsapp' && row.status === 'draft' && <Button size="sm" variant="secondary" onClick={() => setStatus(row, { status: 'published' })}>{t('Publish')}</Button>}
                    {row.template && channel !== 'whatsapp' && row.status === 'published' && <Button size="sm" variant="ghost" onClick={() => setStatus(row, { status: 'draft' })}>{t('Unpublish')}</Button>}
                    {row.template ? (
                        <>
                            <LinkButton size="sm" variant="ghost" href={route('admin.notification-templates.edit', [channel, row.template.id])} icon={<Pencil className="size-4" />}>{t('Edit')}</LinkButton>
                            <Button size="sm" variant="ghost" onClick={() => setDuplicating(row)} icon={<Copy className="size-4" />} aria-label={t('Duplicate')} title={t('Duplicate')} />
                            <ConfirmAction
                                trigger={(open) => <Button size="sm" variant="ghost" onClick={open} icon={<Trash2 className="size-4 text-red-600" />} aria-label={t('Delete')} title={t('Delete')} />}
                                title={t('Delete this template?')}
                                description={channel === 'whatsapp' ? t('WhatsApp messages for this event and language stop until a template is added again.') : t('Notifications go back to the built-in wording.')}
                                href={route('admin.notification-templates.destroy', [channel, row.template.id])}
                                method="delete"
                                confirmLabel={t('Delete')}
                            />
                        </>
                    ) : (
                        <LinkButton size="sm" variant="secondary" href={route('admin.notification-templates.create', { channel, key: row.key, language: row.language })} icon={<Plus className="size-4" />}>{channel === 'whatsapp' ? t('Set up') : t('Customise')}</LinkButton>
                    )}
                </div>
            ),
        },
    ];

    return (
        <AppLayout title={t('Notifications')} area="admin" wide>
            <PageHeader
                title={t('Notifications')}
                description={t('Templates for every channel, the delivery log and test sends. Templates use named variables such as {{client.name}}; previews never send anything.')}
                actions={<Badge tone={whatsapp.configured ? 'green' : 'amber'}>{whatsapp.configured ? t('WhatsApp: :provider, sending as :name', { provider: whatsapp.provider, name: whatsapp.display_name }) : t('WhatsApp not configured')}</Badge>}
            />
            {!whatsapp.configured && (tab === 'whatsapp' || tab === 'log') && <Alert tone="warning" className="mb-5" title={t('WhatsApp is not configured')}>{t('Until it is, WhatsApp deliveries are recorded as “skipped”, never as sent.')} <Link href={whatsapp.settings_url} className="font-medium underline">{t('Open WhatsApp settings')}</Link></Alert>}
            {whatsapp.configured && !whatsapp.enabled && (tab === 'whatsapp' || tab === 'log') && <Alert tone="warning" className="mb-5">{t('WhatsApp alerts are turned off. Deliveries will be skipped until you enable them.')} <Link href={whatsapp.settings_url} className="font-medium underline">{t('Open WhatsApp settings')}</Link></Alert>}

            <Tabs
                className="mb-5"
                active={tab}
                tabs={[
                    ...channels.map((c) => ({ key: c, label: channelLabel[c], href: tabHref(c), count: counts[c] })),
                    { key: 'log', label: t('Delivery log'), href: tabHref('log') },
                    { key: 'test', label: t('Test all'), href: tabHref('test') },
                ]}
            />

            {isChannel && templates && (
                <Card>
                    <CardHeader
                        title={t(':channel templates', { channel: channelLabel[channel] })}
                        description={{
                            email: t('Every email the platform sends. Without a published, active template the built-in wording is used.'),
                            whatsapp: whatsapp.provider_key === 'green_api' ? t('Messages sent as typed through Green-API.') : t('Meta sends only templates approved in WhatsApp Manager. Variables become {{1}}, {{2}} in the text you submit to Meta.'),
                            push: t('Phone notifications in the mobile app: a short title and message.'),
                            in_app: t('The bell inside the app: a short title and message.'),
                        }[channel]}
                    />
                    <DataTable
                        columns={columns}
                        rows={templates}
                        filters={{ ...filters, tab }}
                        searchPlaceholder={t('Search events, names, text…')}
                        empty={t('No templates match these filters.')}
                        toolbar={
                            <>
                                <Select aria-label={t('Group')} wrapperClassName="w-40" value={filters.group ?? ''} onChange={(e) => setFilter('group', e.target.value)} options={groups.map((g) => ({ value: g, label: g }))} placeholder={t('All groups')} />
                                <Select aria-label={t('Status')} wrapperClassName="w-44" value={filters.status ?? ''} onChange={(e) => setFilter('status', e.target.value)} options={statusOptions.map((s) => ({ value: s, label: statusLabel[s] }))} placeholder={t('All statuses')} />
                                <Select aria-label={t('Language')} wrapperClassName="w-32" value={filters.language ?? ''} onChange={(e) => setFilter('language', e.target.value)} options={[{ value: 'en', label: 'English' }, { value: 'ur', label: 'اردو' }]} placeholder={t('All languages')} />
                            </>
                        }
                    />
                </Card>
            )}

            {tab === 'log' && deliveries && (
                <Card>
                    <CardHeader title={t('Delivery log')} description={t('Email, WhatsApp and push. Sent, failed and skipped deliveries are kept here; duplicates are prevented per message and recipient.')} />
                    <div className="flex flex-wrap gap-2 border-b border-navy-100 px-5 py-3 dark:border-navy-800">
                        <Select aria-label={t('Channel')} wrapperClassName="w-32" value={filters.channel ?? ''} onChange={(e) => setFilter('channel', e.target.value)} options={[{ value: 'email', label: t('Email') }, { value: 'whatsapp', label: 'WhatsApp' }, { value: 'push', label: t('Push') }]} placeholder={t('All channels')} />
                        <Select aria-label={t('Status')} wrapperClassName="w-32" value={filters.status ?? ''} onChange={(e) => setFilter('status', e.target.value)} options={['queued', 'sent', 'delivered', 'read', 'failed', 'skipped'].map((s) => ({ value: s, label: t(s.charAt(0).toUpperCase() + s.slice(1)) }))} placeholder={t('All statuses')} />
                        <input defaultValue={filters.event ?? ''} placeholder={t('Event, e.g. appointment')} aria-label={t('Event')} onKeyDown={(e) => e.key === 'Enter' && setFilter('event', (e.target as HTMLInputElement).value)} className="h-10 rounded-lg border-0 px-3 text-sm ring-1 ring-navy-400 dark:bg-navy-900" />
                        <span className="ms-auto flex flex-wrap items-center gap-2 text-xs text-navy-500">
                            {totals.filter((x) => ['sent', 'failed', 'skipped'].includes(x.status)).map((x) => <span key={x.channel + x.status} className="tabular-nums">{x.channel === 'email' ? t('Email') : x.channel === 'push' ? t('Push') : 'WhatsApp'} {t(x.status.charAt(0).toUpperCase() + x.status.slice(1)).toLowerCase()}: <strong>{x.total}</strong></span>)}
                        </span>
                    </div>
                    <div className="overflow-x-auto">
                        <table className="min-w-full text-xs">
                            <tbody className="divide-y divide-navy-100 dark:divide-navy-800">
                                {deliveries.data.length === 0 && <tr><td className="px-4 py-10 text-center text-navy-500">{t('No deliveries yet.')}</td></tr>}
                                {deliveries.data.map((d) => (
                                    <tr key={d.id} className="align-top">
                                        <td className="px-4 py-2 whitespace-nowrap">{formatDateTime(d.created_at, locale)}</td>
                                        <td className="px-2 py-2">{d.channel}<br />{d.event}</td>
                                        <td className="ltr-nums px-2 py-2">{d.recipient}{d.template && <><br /><span className="text-navy-400">{d.template}</span></>}</td>
                                        <td className="px-2 py-2"><StatusBadge value={d.status} label={d.status} />{d.error && <p className="mt-1 text-red-600">{d.error}</p>}</td>
                                        <td className="px-4 py-2">{d.attempts}</td>
                                    </tr>
                                ))}
                            </tbody>
                        </table>
                    </div>
                    <Pagination meta={deliveries} />
                </Card>
            )}

            {tab === 'test' && notificationTest && <NotificationTestPanel info={notificationTest} />}

            {duplicating?.template && <DuplicateDialog channel={channel} row={duplicating} events={events} onClose={() => setDuplicating(null)} />}
        </AppLayout>
    );
}

function DuplicateDialog({ channel, row, events, onClose }: { channel: Channel; row: Row; events: EventOption[]; onClose: () => void }) {
    const t = useT();
    const [language, setLanguage] = useState(row.language === 'en' ? 'ur' : 'en');
    const [key, setKey] = useState(row.key);
    const [error, setError] = useState<string>();
    const [processing, setProcessing] = useState(false);

    function submit() {
        setProcessing(true);
        router.post(route('admin.notification-templates.duplicate', [channel, row.template!.id]), { key, language }, {
            onError: (errors) => setError(Object.values(errors)[0]),
            onFinish: () => setProcessing(false),
        });
    }

    return (
        <Modal
            open
            onClose={onClose}
            title={t('Duplicate template')}
            description={t('The copy is saved as a draft for the event and language you choose. Variables the new event cannot fill are rejected.')}
            footer={<><Button variant="secondary" onClick={onClose}>{t('Cancel')}</Button><Button loading={processing} onClick={submit}>{t('Duplicate')}</Button></>}
        >
            <div className="space-y-4">
                <Select label={t('Language')} value={language} onChange={(e) => setLanguage(e.target.value)} options={[{ value: 'en', label: 'English' }, { value: 'ur', label: 'اردو' }]} />
                <Select label={t('Event')} value={key} onChange={(e) => setKey(e.target.value)} options={events.map((e) => ({ value: e.value, label: `${e.group}: ${e.label}` }))} />
                {error && <Alert tone="danger">{error}</Alert>}
            </div>
        </Modal>
    );
}
