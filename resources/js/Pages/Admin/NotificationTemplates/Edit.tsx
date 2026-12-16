import { router, useForm } from '@inertiajs/react';
import { Bell, Eye, Send, Smartphone } from 'lucide-react';
import { type FocusEvent, useEffect, useRef, useState } from 'react';
import { insertAtCursor, type PlaceholderGroup, PlaceholderPicker } from '@/Components/domain/PlaceholderPicker';
import { RichTextEditor } from '@/Components/domain/RichTextEditor';
import { Alert, Badge, Button, Card, CardHeader, Checkbox, Field, Input, PageHeader, Select, Textarea } from '@/Components/ui';
import AppLayout from '@/Layouts/AppLayout';
import { formatDateTime } from '@/lib/format';
import { postJson } from '@/lib/http';
import { useLocale, useT } from '@/lib/i18n';

type Channel = 'email' | 'whatsapp' | 'push' | 'in_app';

type EmailOptions = {
    logo: 'site' | 'name' | 'custom' | 'none';
    logo_url?: string | null;
    header_style: 'brand' | 'light';
    header_align: 'start' | 'center';
    show_details: boolean;
    show_button: boolean;
    button_label: string | null;
    show_signature: boolean;
    footer_text: string | null;
    show_contact: boolean;
    show_social: boolean;
    show_reason: boolean;
};

type Template = {
    id: number | null;
    name: string | null;
    description: string | null;
    is_active: boolean;
    status: string;
    updated_at: string | null;
    updated_by: string | null;
    subject?: string;
    preheader?: string | null;
    heading?: string | null;
    body?: string;
    options?: EmailOptions;
    body_preview?: string;
    header_type?: string;
    variable_map?: string[];
    meta_body?: string;
    title?: string;
};

type Props = {
    channel: Channel;
    eventKey: string;
    language: 'en' | 'ur';
    event: { label: string; group: string; description: string | null; channels: string[]; groups: string[] };
    events: { value: string; label: string; group: string }[];
    placeholders: PlaceholderGroup[];
    template: Template;
    siteLogo: string | null;
    tester: { email: string; phone: string; has_device: boolean; mailer: string };
    whatsapp: { provider: string; provider_label: string };
};

type Preview = {
    unknown: string[];
    subject?: string;
    preheader?: string | null;
    html?: string;
    text?: string;
    length?: number;
    meta_body?: string;
    variables?: { position: number; key: string; sample: string }[];
    meta_changed?: boolean;
    title?: string;
    body?: string;
};

/**
 * One notification template: fields for its channel, the variable picker, a live preview with
 * sample values (renders only, never sends) and a test send. docs/Features/Notification-Templates.md
 */
export default function Edit({ channel, eventKey, language, event, events, placeholders, template, siteLogo, tester, whatsapp }: Props) {
    const t = useT();
    const { locale } = useLocale();
    const isNew = template.id === null;
    const dir = language === 'ur' ? 'rtl' : 'ltr';
    const channelLabel: Record<Channel, string> = { email: t('Email'), whatsapp: 'WhatsApp', push: t('Push'), in_app: t('In-app') };

    const form = useForm({
        key: eventKey,
        language,
        name: template.name ?? '',
        description: template.description ?? '',
        is_active: template.is_active,
        status: template.status,
        subject: template.subject ?? '',
        preheader: template.preheader ?? '',
        heading: template.heading ?? '',
        body: template.body ?? '',
        options: (template.options ?? {}) as EmailOptions,
        logo_file: null as File | null,
        body_preview: template.body_preview ?? '',
        header_type: template.header_type ?? 'none',
        title: template.title ?? '',
    });
    const errors = form.errors as Record<string, string | undefined>;

    // The field the picker inserts into: the last text field focused, or the email body editor.
    const active = useRef<{ field: string; label: string; element: HTMLInputElement | HTMLTextAreaElement | null } | null>(null);
    const [activeLabel, setActiveLabel] = useState<string | null>(null);
    const richInsert = useRef<((key: string) => void) | null>(null);

    function track(field: string, label: string) {
        return (e: FocusEvent<HTMLInputElement | HTMLTextAreaElement>) => {
            active.current = { field, label, element: e.currentTarget };
            setActiveLabel(label);
        };
    }

    function insert(key: string) {
        const target = active.current ?? (channel === 'email' ? { field: 'body', label: t('Message'), element: null } : channel === 'whatsapp' ? { field: 'body_preview', label: t('Message'), element: null } : { field: 'body', label: t('Message'), element: null });
        if (channel === 'email' && target.field === 'body') {
            richInsert.current?.(key);
            return;
        }
        const current = target.field === 'footer_text' ? (form.data.options.footer_text ?? '') : String(form.data[target.field as keyof typeof form.data] ?? '');
        const { value, caret } = insertAtCursor(target.element, current, key);
        if (target.field === 'footer_text') {
            form.setData('options', { ...form.data.options, footer_text: value });
        } else {
            form.setData(target.field as 'subject', value);
        }
        window.requestAnimationFrame(() => {
            target.element?.focus();
            target.element?.setSelectionRange(caret, caret);
        });
    }

    const setOption = <K extends keyof EmailOptions>(name: K, value: EmailOptions[K]) => form.setData('options', { ...form.data.options, [name]: value });

    // Live preview, debounced; the server renders with sample values and sends nothing.
    const [preview, setPreview] = useState<Preview | null>(null);
    const [previewError, setPreviewError] = useState<string | null>(null);
    const { logo_file: _file, ...previewData } = form.data;
    void _file;
    const previewKey = JSON.stringify(previewData);
    useEffect(() => {
        const timer = window.setTimeout(async () => {
            const response = await postJson<Preview & { message?: string }>(route('admin.notification-templates.preview', channel), { ...previewData, id: template.id });
            if (response.ok) {
                setPreview(response.data);
                setPreviewError(null);
            } else {
                setPreviewError(response.data.message ?? t('The preview could not be rendered.'));
            }
        }, 400);
        return () => window.clearTimeout(timer);
        // eslint-disable-next-line react-hooks/exhaustive-deps
    }, [previewKey]);

    function save() {
        const options = { preserveScroll: true };
        if (channel === 'email') {
            form.transform((data) => ({ ...data, ...(isNew ? {} : { _method: 'put' }) }));
            form.post(isNew ? route('admin.notification-templates.store', channel) : route('admin.notification-templates.update', [channel, template.id!]), { ...options, forceFormData: true, onSuccess: () => form.setData('logo_file', null) });
        } else if (isNew) {
            form.post(route('admin.notification-templates.store', channel), options);
        } else {
            form.put(route('admin.notification-templates.update', [channel, template.id!]), options);
        }
    }

    // Test send: the draft as typed, with sample values, to the admin (or a typed address / number).
    const [to, setTo] = useState(channel === 'email' ? tester.email : channel === 'whatsapp' ? tester.phone : '');
    const [testing, setTesting] = useState(false);
    function sendTest() {
        setTesting(true);
        router.post(route('admin.notification-templates.test', channel), { ...previewData, id: template.id, to }, { preserveScroll: true, onFinish: () => setTesting(false) });
    }

    const switchTo = (key: string, lang: string) => router.get(route('admin.notification-templates.create', { channel, key, language: lang }));
    const statusOptions = channel === 'whatsapp'
        ? [{ value: 'pending', label: t('Pending approval') }, { value: 'approved', label: t('Approved') }, { value: 'rejected', label: t('Rejected') }, { value: 'disabled', label: t('Disabled') }]
        : [{ value: 'draft', label: t('Draft') }, { value: 'published', label: t('Published') }];
    const unknown = preview?.unknown ?? [];

    return (
        <AppLayout title={`${channelLabel[channel]}: ${event.label}`} area="admin" wide>
            <PageHeader
                title={event.label}
                description={event.description ?? undefined}
                breadcrumbs={[{ label: t('Notifications'), href: route('admin.notifications.index', { tab: channel }) }, { label: t(':channel templates', { channel: channelLabel[channel] }), href: route('admin.notifications.index', { tab: channel }) }, { label: isNew ? t('New') : t('Edit') }]}
                actions={
                    <div className="flex items-center gap-2">
                        <Badge>{language === 'ur' ? 'اردو' : 'English'}</Badge>
                        <Badge tone="navy">{event.group}</Badge>
                    </div>
                }
            />

            <div className="grid gap-6 xl:grid-cols-[minmax(0,1fr)_22rem]">
                <div className="space-y-6">
                    {errors.placeholders && <Alert tone="danger">{errors.placeholders}</Alert>}
                    {unknown.length > 0 && !errors.placeholders && <Alert tone="warning">{t('Not available for this event: :list. Use the variables listed beside the editor.', { list: unknown.map((k) => `{{${k}}}`).join(', ') })}</Alert>}

                    <Card>
                        <CardHeader title={t('Template')} description={!isNew && template.updated_at ? t('Last updated :when by :who', { when: formatDateTime(template.updated_at, locale), who: template.updated_by ?? '—' }) : t('Not saved yet. Until it is saved and switched on, the built-in wording is used.')} />
                        <div className="grid gap-4 p-5 sm:grid-cols-2">
                            {isNew ? (
                                <>
                                    <Select label={t('Event')} value={form.data.key} onChange={(e) => switchTo(e.target.value, language)} options={events.map((e) => ({ value: e.value, label: `${e.group}: ${e.label}` }))} error={errors.key} />
                                    <Select label={t('Language')} value={language} onChange={(e) => switchTo(form.data.key, e.target.value)} options={[{ value: 'en', label: 'English' }, { value: 'ur', label: 'اردو' }]} />
                                </>
                            ) : (
                                <Field label={t('Event')} error={errors.key}>{() => <p className="text-sm"><span className="font-medium">{event.label}</span> <code className="text-xs text-navy-500" dir="ltr">{eventKey}</code></p>}</Field>
                            )}
                            <Input
                                label={channel === 'whatsapp' ? t('Meta template name') : t('Template name')}
                                value={form.data.name}
                                onChange={(e) => form.setData('name', e.target.value)}
                                error={errors.name}
                                required={channel === 'whatsapp'}
                                dir="ltr"
                                hint={channel === 'whatsapp' ? t('Exactly as in WhatsApp Manager: lowercase, numbers, underscores.') : t('For admins only, e.g. “Hearing reminder (formal)”.')}
                            />
                            <Input wrapperClassName={isNew ? 'sm:col-span-2' : ''} label={t('Internal description')} value={form.data.description} onChange={(e) => form.setData('description', e.target.value)} error={errors.description} hint={t('Not sent. A note for other admins.')} />
                        </div>
                    </Card>

                    {channel === 'email' && (
                        <>
                            <Card>
                                <CardHeader title={t('Message')} />
                                <div className="space-y-4 p-5">
                                    <Input label={t('Subject')} value={form.data.subject} onChange={(e) => form.setData('subject', e.target.value)} onFocus={track('subject', t('Subject'))} error={errors.subject} required dir={dir} />
                                    <Input label={t('Preheader')} value={form.data.preheader} onChange={(e) => form.setData('preheader', e.target.value)} onFocus={track('preheader', t('Preheader'))} error={errors.preheader} dir={dir} hint={t('The grey line inbox lists show after the subject.')} />
                                    <Input label={t('Heading')} value={form.data.heading} onChange={(e) => form.setData('heading', e.target.value)} onFocus={track('heading', t('Heading'))} error={errors.heading} dir={dir} />
                                    <Field label={t('Body')} error={errors.body} required>
                                        {() => (
                                            <div
                                                className="overflow-hidden rounded-lg ring-1 ring-navy-200 dark:ring-navy-700"
                                                onFocusCapture={() => {
                                                    active.current = { field: 'body', label: t('Body'), element: null };
                                                    setActiveLabel(t('Body'));
                                                }}
                                            >
                                                <RichTextEditor value={form.data.body} onChange={(html) => form.setData('body', html)} dir={dir} compact minHeight="260px" insertRef={richInsert} emptyHint={t('Write the email. Insert variables from the list.')} />
                                            </div>
                                        )}
                                    </Field>
                                </div>
                            </Card>

                            <Card>
                                <CardHeader title={t('Header and footer')} description={t('Colours follow the brand colours in Settings → Branding.')} />
                                <div className="grid gap-4 p-5 sm:grid-cols-2">
                                    <Select
                                        label={t('Logo')}
                                        value={form.data.options.logo}
                                        onChange={(e) => setOption('logo', e.target.value as EmailOptions['logo'])}
                                        options={[{ value: 'site', label: t('Site logo') }, { value: 'name', label: t('Platform name as text') }, { value: 'custom', label: t('Upload a logo for this email') }, { value: 'none', label: t('No logo') }]}
                                        hint={form.data.options.logo === 'site' && !siteLogo ? t('No site logo is uploaded; the name is shown.') : undefined}
                                    />
                                    {form.data.options.logo === 'custom' ? (
                                        <Field label={t('Logo image')} error={errors.logo_file} hint={t('PNG or JPG, up to 1 MB. About 200 × 60 px works best.')}>
                                            {(id) => (
                                                <div className="flex items-center gap-3">
                                                    {form.data.options.logo_url && !form.data.logo_file && <img src={form.data.options.logo_url} alt="" className="h-10 max-w-32 rounded bg-navy-50 object-contain p-1" />}
                                                    <input id={id} type="file" accept="image/png,image/jpeg" onChange={(e) => form.setData('logo_file', e.target.files?.[0] ?? null)} className="text-sm" />
                                                </div>
                                            )}
                                        </Field>
                                    ) : (
                                        <div className="hidden sm:block" />
                                    )}
                                    <Select label={t('Header style')} value={form.data.options.header_style} onChange={(e) => setOption('header_style', e.target.value as EmailOptions['header_style'])} options={[{ value: 'brand', label: t('Brand colour band') }, { value: 'light', label: t('White with a brand line') }]} />
                                    <Select label={t('Header alignment')} value={form.data.options.header_align} onChange={(e) => setOption('header_align', e.target.value as EmailOptions['header_align'])} options={[{ value: 'start', label: t('Start') }, { value: 'center', label: t('Centre') }]} />
                                    <div className="space-y-2 sm:col-span-2">
                                        <p className="text-sm font-medium text-navy-800 dark:text-navy-200">{t('Show')}</p>
                                        <div className="grid gap-2 sm:grid-cols-2">
                                            <Checkbox label={t('Details table (date, court, case…)')} checked={form.data.options.show_details} onChange={(e) => setOption('show_details', e.target.checked)} />
                                            <Checkbox label={t('Action button')} checked={form.data.options.show_button} onChange={(e) => setOption('show_button', e.target.checked)} />
                                            <Checkbox label={t('Signature (“Regards, …”)')} checked={form.data.options.show_signature} onChange={(e) => setOption('show_signature', e.target.checked)} />
                                            <Checkbox label={t('Contact details in the footer')} checked={form.data.options.show_contact} onChange={(e) => setOption('show_contact', e.target.checked)} />
                                            <Checkbox label={t('Social links in the footer')} checked={form.data.options.show_social} onChange={(e) => setOption('show_social', e.target.checked)} />
                                            <Checkbox label={t('Why the recipient gets this email')} checked={form.data.options.show_reason} onChange={(e) => setOption('show_reason', e.target.checked)} />
                                        </div>
                                    </div>
                                    {form.data.options.show_button && <Input label={t('Button label')} value={form.data.options.button_label ?? ''} onChange={(e) => setOption('button_label', e.target.value)} dir={dir} hint={t('Leave empty for the default label of this event.')} />}
                                    <Textarea wrapperClassName="sm:col-span-2" label={t('Footer text')} rows={2} value={form.data.options.footer_text ?? ''} onChange={(e) => setOption('footer_text', e.target.value)} onFocus={track('footer_text', t('Footer text'))} error={errors['options.footer_text']} dir={dir} />
                                </div>
                            </Card>
                        </>
                    )}

                    {channel === 'whatsapp' && (
                        <Card>
                            <CardHeader title={t('Message')} description={whatsapp.provider === 'meta' ? t('Write with named variables. The text you submit to Meta, with {{1}}, {{2}}…, is shown under the preview.') : t('Sent as typed through :provider, with the variables filled in.', { provider: whatsapp.provider_label })} />
                            <div className="space-y-4 p-5">
                                <Textarea label={t('Message')} rows={7} value={form.data.body_preview} onChange={(e) => form.setData('body_preview', e.target.value)} onFocus={track('body_preview', t('Message'))} error={errors.body_preview} required dir={dir} hint={t(':count / 1024 characters', { count: form.data.body_preview.length })} />
                                <Select label={t('Header')} value={form.data.header_type} onChange={(e) => form.setData('header_type', e.target.value)} options={[{ value: 'none', label: t('None') }, { value: 'document', label: t('PDF document (attached when the event has one)') }]} error={errors.header_type} />
                            </div>
                        </Card>
                    )}

                    {(channel === 'push' || channel === 'in_app') && (
                        <Card>
                            <CardHeader title={t('Message')} description={channel === 'push' ? t('Phones cut long text: keep the title under 50 characters and the message under 150.') : t('Shown in the bell inside the app.')} />
                            <div className="space-y-4 p-5">
                                <Input label={t('Title')} value={form.data.title} onChange={(e) => form.setData('title', e.target.value)} onFocus={track('title', t('Title'))} error={errors.title} required dir={dir} hint={t(':count characters', { count: form.data.title.length })} />
                                <Textarea label={t('Message')} rows={4} value={form.data.body} onChange={(e) => form.setData('body', e.target.value)} onFocus={track('body', t('Message'))} error={errors.body} required dir={dir} hint={t(':count / 500 characters', { count: form.data.body.length })} />
                            </div>
                        </Card>
                    )}

                    <Card>
                        <div className="flex flex-col gap-4 p-5 sm:flex-row sm:items-end">
                            <Select wrapperClassName="sm:w-56" label={channel === 'whatsapp' ? t('Approval status') : t('Status')} value={form.data.status} onChange={(e) => form.setData('status', e.target.value)} options={statusOptions} error={errors.status} hint={channel === 'whatsapp' && whatsapp.provider === 'meta' ? t('Mark approved only after Meta approves it.') : undefined} />
                            <Checkbox className="sm:mb-2.5" label={t('Active')} checked={form.data.is_active} onChange={(e) => form.setData('is_active', e.target.checked)} />
                            <div className="flex gap-2 sm:ms-auto">
                                <Button variant="secondary" onClick={() => router.visit(route('admin.notifications.index', { tab: channel }))}>{t('Back')}</Button>
                                <Button loading={form.processing} onClick={save}>{isNew ? t('Create template') : t('Save changes')}</Button>
                            </div>
                        </div>
                    </Card>

                    <Card>
                        <CardHeader title={<span className="inline-flex items-center gap-2"><Eye className="size-4" />{t('Preview')}</span>} description={t('With sample values. Nothing is sent.')} />
                        <div className="p-5">
                            {previewError && <Alert tone="danger" className="mb-4">{previewError}</Alert>}
                            {!preview && !previewError && <div className="h-40 animate-pulse rounded-lg bg-navy-50 dark:bg-navy-800" />}
                            {preview && channel === 'email' && (
                                <div className="space-y-3">
                                    <div className="rounded-lg border border-navy-100 px-4 py-3 text-sm dark:border-navy-800">
                                        <p className="font-semibold text-navy-900 dark:text-white" dir={dir}>{preview.subject}</p>
                                        {preview.preheader && <p className="text-navy-500" dir={dir}>{preview.preheader}</p>}
                                    </div>
                                    <iframe title={t('Email preview')} srcDoc={preview.html} sandbox="" className="h-[720px] w-full rounded-lg border border-navy-100 bg-white dark:border-navy-800" />
                                </div>
                            )}
                            {preview && channel === 'whatsapp' && (
                                <div className="space-y-4">
                                    <div className="rounded-xl bg-[#e5ddd5] p-4">
                                        <div className="max-w-md rounded-lg rounded-ss-none bg-white px-3 py-2 text-sm whitespace-pre-wrap text-[#111b21] shadow-sm" dir={dir}>{preview.text}</div>
                                    </div>
                                    <p className={(preview.length ?? 0) > 1024 ? 'text-xs text-red-600' : 'text-xs text-navy-500'}>{t(':count / 1024 characters with sample values', { count: preview.length ?? 0 })}</p>
                                    {whatsapp.provider === 'meta' && (
                                        <div className="rounded-lg border border-navy-100 dark:border-navy-800">
                                            <p className="border-b border-navy-100 px-4 py-2 text-xs font-semibold text-navy-600 dark:border-navy-800">{t('Text to submit in WhatsApp Manager')}</p>
                                            <pre className="px-4 py-3 text-xs whitespace-pre-wrap" dir={dir}>{preview.meta_body}</pre>
                                            {(preview.variables ?? []).length > 0 && (
                                                <table className="w-full border-t border-navy-100 text-xs dark:border-navy-800">
                                                    <tbody className="divide-y divide-navy-100 dark:divide-navy-800">
                                                        {preview.variables!.map((v) => <tr key={v.position}><td className="px-4 py-1.5 font-mono">{`{{${v.position}}}`}</td><td className="px-2 py-1.5 font-mono text-gold-700" dir="ltr">{`{{${v.key}}}`}</td><td className="px-4 py-1.5 text-navy-500">{v.sample}</td></tr>)}
                                                    </tbody>
                                                </table>
                                            )}
                                        </div>
                                    )}
                                    {preview.meta_changed && <Alert tone="warning">{t('The text submitted to Meta changes. Submit the new text in WhatsApp Manager and set the status back to pending until it is approved.')}</Alert>}
                                </div>
                            )}
                            {preview && channel === 'push' && (
                                <div className="mx-auto max-w-sm rounded-2xl bg-navy-900 p-3">
                                    <div className="flex gap-3 rounded-xl bg-white/95 p-3 shadow">
                                        <span className="grid size-9 shrink-0 place-items-center rounded-lg bg-navy-900 text-gold-400"><Smartphone className="size-4" /></span>
                                        <div className="min-w-0" dir={dir}>
                                            <p className="text-sm font-semibold text-navy-900">{preview.title}</p>
                                            <p className="line-clamp-4 text-sm text-navy-700">{preview.body}</p>
                                        </div>
                                    </div>
                                </div>
                            )}
                            {preview && channel === 'in_app' && (
                                <div className="max-w-md rounded-lg border border-navy-100 dark:border-navy-800">
                                    <div className="flex gap-3 p-4" dir={dir}>
                                        <span className="grid size-8 shrink-0 place-items-center rounded-full bg-gold-100 text-gold-700"><Bell className="size-4" /></span>
                                        <div>
                                            <p className="text-sm font-semibold text-navy-900 dark:text-white">{preview.title}</p>
                                            <p className="text-sm text-navy-600 dark:text-navy-300">{preview.body}</p>
                                        </div>
                                    </div>
                                </div>
                            )}
                        </div>
                    </Card>
                </div>

                <aside className="space-y-6 xl:sticky xl:top-20 xl:self-start">
                    <Card>
                        <CardHeader title={t('Variables')} description={t('Only what this event can fill.')} />
                        <PlaceholderPicker groups={placeholders} onInsert={insert} target={activeLabel} />
                    </Card>
                    <Card>
                        <CardHeader title={<span className="inline-flex items-center gap-2"><Send className="size-4" />{t('Send a test')}</span>} description={t('Sends this draft once, as typed, with sample values. Saving is not needed.')} />
                        <div className="space-y-3 p-5">
                            {channel === 'email' && <Input label={t('Send to')} type="email" value={to} onChange={(e) => setTo(e.target.value)} dir="ltr" hint={tester.mailer === 'log' ? t('The mailer is set to log: the email is written to the log file.') : undefined} />}
                            {channel === 'whatsapp' && <Input label={t('WhatsApp number')} value={to} onChange={(e) => setTo(e.target.value)} dir="ltr" placeholder="03001234567" />}
                            {channel === 'push' && <p className="text-sm text-navy-600 dark:text-navy-300">{tester.has_device ? t('Goes to your phone (the mobile app signed in with this admin account).') : t('Sign in to the mobile app with your admin account on your phone first; the test push goes there.')}</p>}
                            {channel === 'in_app' && <p className="text-sm text-navy-600 dark:text-navy-300">{t('Added to your own bell.')}</p>}
                            <Button className="w-full" variant="secondary" loading={testing} disabled={channel === 'push' && !tester.has_device} onClick={sendTest} icon={<Send className="size-4" />}>{t('Send test')}</Button>
                        </div>
                    </Card>
                </aside>
            </div>
        </AppLayout>
    );
}
