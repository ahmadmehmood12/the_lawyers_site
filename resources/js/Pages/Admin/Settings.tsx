import { router, useForm, usePage } from '@inertiajs/react';
import { TypographySettings, type TypographyPayload } from '@/Components/domain/TypographySettings';
import { type NotificationTestInfo } from '@/Components/domain/NotificationTestPanel';
import { type WhatsAppSettings, WhatsAppSettingsPanel } from '@/Components/domain/WhatsAppSettingsPanel';
import { Alert, Badge, Button, buttonClasses, Card, CardBody, CardHeader, Checkbox, DetailList, Input, PageHeader, Select, Tabs, Textarea } from '@/Components/ui';
import { useState } from 'react';
import AppLayout from '@/Layouts/AppLayout';
import { useT } from '@/lib/i18n';
import type { AuthMedia, SharedProps } from '@/types';
import type { SelectOption } from '@/types/domain';


type MailSettings = { mailer: string; scheme: string | null; host: string | null; port: string; username: string | null; from_address: string | null; from_name: string | null; has_password: boolean };

type Branding = {
    site_name: string;
    site_tagline: string;
    logo_url: string | null;
    favicon_url: string | null;
    social: Record<'facebook' | 'instagram' | 'youtube' | 'linkedin' | 'x' | 'whatsapp', string>;
    contact: { email: string; phone: string; address: string };
};

const fileClasses = 'block w-full text-sm text-navy-700 file:me-3 file:rounded-md file:border-0 file:bg-navy-100 file:px-3 file:py-2 file:text-sm file:font-medium file:text-navy-800 hover:file:bg-navy-200 dark:text-navy-200 dark:file:bg-navy-800 dark:file:text-navy-100';

type GoogleCalendarSettings = { enabled: boolean; active: boolean; has_credentials: boolean; redirect_url: string; scope: string; platform: { connected: boolean; email: string | null; connected_at: string | null }; connected_lawyers: number };
type GoogleSettings = { enabled: boolean; client_id: string; has_secret: boolean; configured: boolean; redirect_url: string; calendar: GoogleCalendarSettings };

type MobileApp = {
    app_name: string; icon_url: string | null; push_enabled: boolean; push_ready: boolean;
    fcm_project_id: string; has_fcm_credentials: boolean;
    ios_app_version: string; ios_min_version: string; ios_app_url: string;
    android_app_version: string; android_min_version: string; android_app_url: string; google_ios_client_id: string; google_android_client_id: string;
    force_update: boolean; maintenance: boolean; maintenance_message: string;
};

export default function Settings({ settings, plans, env, whatsapp, notificationTest, mail, branding, authMedia, google, mobileApp, typography }: { settings: Record<string, string | null>; plans: SelectOption[]; env: Record<string, string | boolean>; whatsapp: WhatsAppSettings; notificationTest: NotificationTestInfo; mail: MailSettings; branding: Branding; authMedia: AuthMedia; google: GoogleSettings; mobileApp: MobileApp; typography: TypographyPayload }) {
    const t = useT();
    const { auth } = usePage<SharedProps>().props;
    const brand = useForm<{ site_name: string; site_tagline: string; logo: File | null; favicon: File | null; remove_logo: boolean; remove_favicon: boolean; contact_email: string; contact_phone: string; contact_address: string } & Record<`social_${keyof Branding['social']}`, string>>({
        site_name: branding.site_name,
        site_tagline: branding.site_tagline,
        logo: null,
        favicon: null,
        remove_logo: false,
        remove_favicon: false,
        social_facebook: branding.social.facebook,
        social_instagram: branding.social.instagram,
        social_youtube: branding.social.youtube,
        social_linkedin: branding.social.linkedin,
        social_x: branding.social.x,
        social_whatsapp: branding.social.whatsapp,
        contact_email: branding.contact.email,
        contact_phone: branding.contact.phone,
        contact_address: branding.contact.address,
    });
    const smtp = useForm({
        mail_mailer: mail.mailer ?? 'log',
        mail_scheme: mail.scheme ?? '',
        mail_host: mail.host ?? '',
        mail_port: mail.port ?? '',
        mail_username: mail.username ?? '',
        mail_password: '',
        mail_from_address: mail.from_address ?? '',
        mail_from_name: mail.from_name ?? '',
        clear_password: false,
    });
    const testMail = useForm({ to: auth.user?.email ?? '' });
    const googleForm = useForm({ enabled: google.enabled ? '1' : '0', client_id: google.client_id, client_secret: '', clear_secret: false });
    const appForm = useForm<{ app_name: string; icon: File | null; remove_icon: boolean; push_enabled: string; fcm_project_id: string; fcm_credentials_json: string; clear_fcm_credentials: boolean; ios_app_version: string; ios_min_version: string; ios_app_url: string; android_app_version: string; android_min_version: string; android_app_url: string; app_force_update: string; app_maintenance: string; app_maintenance_message: string; google_ios_client_id: string; google_android_client_id: string }>({
        app_name: mobileApp.app_name, icon: null, remove_icon: false,
        push_enabled: mobileApp.push_enabled ? '1' : '0', fcm_project_id: mobileApp.fcm_project_id, fcm_credentials_json: '', clear_fcm_credentials: false,
        ios_app_version: mobileApp.ios_app_version, ios_min_version: mobileApp.ios_min_version, ios_app_url: mobileApp.ios_app_url,
        android_app_version: mobileApp.android_app_version, android_min_version: mobileApp.android_min_version, android_app_url: mobileApp.android_app_url,
        app_force_update: mobileApp.force_update ? '1' : '0', app_maintenance: mobileApp.maintenance ? '1' : '0', app_maintenance_message: mobileApp.maintenance_message,
        google_ios_client_id: mobileApp.google_ios_client_id ?? '', google_android_client_id: mobileApp.google_android_client_id ?? '',
    });
    const media = useForm<{ enabled: string; mode: string; heading: string; description: string; heading_ur: string; description_ur: string; image: File | null; video: File | null; poster: File | null; remove_image: boolean; remove_video: boolean; remove_poster: boolean }>({
        enabled: authMedia.enabled ? '1' : '0',
        mode: authMedia.mode,
        heading: authMedia.heading,
        description: authMedia.description,
        heading_ur: authMedia.heading_ur,
        description_ur: authMedia.description_ur,
        image: null,
        video: null,
        poster: null,
        remove_image: false,
        remove_video: false,
        remove_poster: false,
    });
    const socialFields: { key: keyof Branding['social']; label: string; placeholder: string }[] = [
        { key: 'facebook', label: 'Facebook', placeholder: 'https://facebook.com/…' },
        { key: 'instagram', label: 'Instagram', placeholder: 'https://instagram.com/…' },
        { key: 'youtube', label: 'YouTube', placeholder: 'https://youtube.com/@…' },
        { key: 'linkedin', label: 'LinkedIn', placeholder: 'https://linkedin.com/company/…' },
        { key: 'x', label: 'X (Twitter)', placeholder: 'https://x.com/…' },
        { key: 'whatsapp', label: 'WhatsApp', placeholder: 'https://wa.me/92…' },
    ];
    const form = useForm({ default_plan: settings.default_plan ?? 'basic', support_email: settings.support_email ?? '', ai_enabled: settings.ai_enabled ?? '0', ai_redact_personal_data: settings.ai_redact_personal_data ?? '1', reviews_require_moderation: settings.reviews_require_moderation ?? '1', site_theme: settings.site_theme ?? 'navy-gold' });
    const yesNo = [{ value: '1', label: t('Yes') }, { value: '0', label: t('No') }];
    const themes = [
        { value: 'navy-gold', label: t('Navy & gold'), hint: t('Classic authority palette (default).'), swatches: ['#0f1e36', '#cfa33b', '#faf8f3'] },
        { value: 'white-green', label: t('White & green'), hint: t('White paper, deep legal green and gold.'), swatches: ['#0f2c1e', '#cfa33b', '#ffffff'] },
    ];
    const settingsTabs = [
        { key: 'general', label: t('General') },
        { key: 'branding', label: t('Branding & contact') },
        { key: 'email', label: t('Email (SMTP)') },
        { key: 'whatsapp', label: t('WhatsApp') },
        { key: 'typography', label: t('Typography') },
        { key: 'signin', label: t('Sign-in page') },
        { key: 'mobile', label: t('Mobile app') },
    ];
    const [tab, setTab] = useState(() => {
        const requested = typeof window !== 'undefined' ? new URLSearchParams(window.location.search).get('tab') : null;
        return settingsTabs.some((x) => x.key === requested) ? (requested as string) : 'general';
    });
    function selectTab(key: string) {
        setTab(key);
        const url = new URL(window.location.href);
        url.searchParams.set('tab', key);
        window.history.replaceState(window.history.state, '', url);
    }
    const savedSecret = (has: boolean) => (has ? t('A secret is saved. Leave blank to keep it.') : t('No secret saved yet.'));
    return (
        <AppLayout title={t('Settings')} area="admin" wide>
            <PageHeader title={t('Platform settings')} description={t('Each part of the platform has its own tab. Changes save per tab.')} />
            <Tabs className="mb-6" active={tab} onChange={selectTab} tabs={settingsTabs} />
            {tab === 'general' && (
                <div className="grid items-start gap-6 lg:grid-cols-2">
                <Card>
                    <CardHeader title={t('General')} />
                    <CardBody className="space-y-4">
                        <div className="space-y-2">
                            <p className="text-sm font-medium text-navy-800 dark:text-navy-200">{t('Site theme')}</p>
                            <div className="grid gap-2 sm:grid-cols-2" role="radiogroup" aria-label={t('Site theme')}>
                                {themes.map((theme) => (
                                    <button
                                        key={theme.value}
                                        type="button"
                                        role="radio"
                                        aria-checked={form.data.site_theme === theme.value}
                                        onClick={() => form.setData('site_theme', theme.value)}
                                        className={`rounded-lg border p-3 text-start transition-colors ${form.data.site_theme === theme.value ? 'border-navy-900 ring-1 ring-navy-900 dark:border-gold-500 dark:ring-gold-500' : 'border-navy-100 hover:border-navy-300 dark:border-navy-700'}`}
                                    >
                                        <span className="flex gap-1" aria-hidden>
                                            {theme.swatches.map((color) => <span key={color} className="size-5 rounded-full border border-black/10" style={{ backgroundColor: color }} />)}
                                        </span>
                                        <span className="mt-2 block text-sm font-semibold">{theme.label}</span>
                                        <span className="block text-xs text-navy-500 dark:text-navy-400">{theme.hint}</span>
                                    </button>
                                ))}
                            </div>
                        </div>
                        <Select label={t('Plan for new organizations')} value={form.data.default_plan} onChange={(e) => form.setData('default_plan', e.target.value)} options={plans} />
                        <Input label={t('Support email')} type="email" value={form.data.support_email} onChange={(e) => form.setData('support_email', e.target.value)} error={form.errors.support_email} />
                        <Select label={t('Enable AI assistant')} value={form.data.ai_enabled} onChange={(e) => form.setData('ai_enabled', e.target.value)} options={yesNo} hint={env.ai ? undefined : t('No AI provider key is configured on the server.')} />
                        <Select label={t('Mask personal data before sending to AI')} value={form.data.ai_redact_personal_data} onChange={(e) => form.setData('ai_redact_personal_data', e.target.value)} options={yesNo} />
                        {form.data.ai_redact_personal_data === '0' && <Alert tone="warning">{t('Disabling masking sends client names and identifiers to the AI provider.')}</Alert>}
                        <Button loading={form.processing} onClick={() => form.put(route('admin.settings.update'), { preserveScroll: true })}>{t('Save')}</Button>
                    </CardBody>
                </Card>
                <Card>
                    <CardHeader title={t('Server configuration')} description={t('Non-secret values shown here come from the server environment.')} />
                    <CardBody><DetailList columns={1} items={Object.entries(env).map(([k, v]) => ({ label: k, value: typeof v === 'boolean' ? (v ? t('Configured') : t('Awaiting credentials')) : String(v) }))} /></CardBody>
                </Card>
                </div>
            )}
            {tab === 'branding' && (
                <div className="grid gap-6">
                <Card>
                    <CardHeader title={t('Branding and social links')} description={t('The site name, logo and favicon appear in the header, footer, emails and WhatsApp alerts. Social links show in the footer only when filled.')} />
                    <CardBody className="space-y-5">
                        <div className="grid gap-4 sm:grid-cols-2">
                            <Input label={t('Website name')} required value={brand.data.site_name} onChange={(e) => brand.setData('site_name', e.target.value)} error={brand.errors.site_name} />
                            <Input label={t('Tagline')} value={brand.data.site_tagline} onChange={(e) => brand.setData('site_tagline', e.target.value)} error={brand.errors.site_tagline} hint={t('One line under the name in the footer.')} />
                            <div className="space-y-2">
                                <p className="text-sm font-medium text-navy-800 dark:text-navy-200">{t('Logo')}</p>
                                {branding.logo_url && <img src={branding.logo_url} alt="" className="h-12 w-auto rounded border border-navy-100 bg-white p-1 dark:border-navy-700" />}
                                <input type="file" accept="image/png,image/jpeg,image/webp" className={fileClasses} onChange={(e) => brand.setData('logo', e.target.files?.[0] ?? null)} aria-label={t('Logo')} />
                                <p className="text-xs text-navy-500 dark:text-navy-400">{t('PNG, JPG or WebP, up to 2 MB. A square or wide mark works best.')}</p>
                                {brand.errors.logo && <p className="text-xs text-red-600">{brand.errors.logo}</p>}
                                {branding.logo_url && <Checkbox label={t('Remove the current logo')} checked={brand.data.remove_logo} onChange={(e) => brand.setData('remove_logo', e.target.checked)} />}
                            </div>
                            <div className="space-y-2">
                                <p className="text-sm font-medium text-navy-800 dark:text-navy-200">{t('Favicon')}</p>
                                {branding.favicon_url && <img src={branding.favicon_url} alt="" className="size-10 rounded border border-navy-100 bg-white p-1 dark:border-navy-700" />}
                                <input type="file" accept="image/png,image/x-icon,image/vnd.microsoft.icon,image/webp,image/jpeg" className={fileClasses} onChange={(e) => brand.setData('favicon', e.target.files?.[0] ?? null)} aria-label={t('Favicon')} />
                                <p className="text-xs text-navy-500 dark:text-navy-400">{t('ICO or PNG, up to 512 KB. 64 × 64 pixels or larger.')}</p>
                                {brand.errors.favicon && <p className="text-xs text-red-600">{brand.errors.favicon}</p>}
                                {branding.favicon_url && <Checkbox label={t('Remove the current favicon')} checked={brand.data.remove_favicon} onChange={(e) => brand.setData('remove_favicon', e.target.checked)} />}
                            </div>
                        </div>
                        <div className="grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
                            {socialFields.map((field) => (
                                <Input key={field.key} label={field.label} type="url" placeholder={field.placeholder} value={brand.data[`social_${field.key}`]} onChange={(e) => brand.setData(`social_${field.key}`, e.target.value)} error={brand.errors[`social_${field.key}`]} />
                            ))}
                        </div>
                        <div className="space-y-2">
                            <p className="text-sm font-medium">{t('Footer contact details')}</p>
                            <p className="text-xs text-navy-500">{t('Shown in the website footer under the social icons, one per line. Leave empty to hide.')}</p>
                            <div className="grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
                                <Input label={t('Email')} type="email" placeholder="info@example.pk" value={brand.data.contact_email} onChange={(e) => brand.setData('contact_email', e.target.value)} error={brand.errors.contact_email} />
                                <Input label={t('Phone')} type="tel" placeholder="+92 300 1234567" value={brand.data.contact_phone} onChange={(e) => brand.setData('contact_phone', e.target.value)} error={brand.errors.contact_phone} />
                                <Input label={t('Address')} placeholder={t('Office, street, city')} value={brand.data.contact_address} onChange={(e) => brand.setData('contact_address', e.target.value)} error={brand.errors.contact_address} />
                            </div>
                        </div>
                        <Button loading={brand.processing} onClick={() => brand.post(route('admin.branding-settings.update'), { preserveScroll: true, forceFormData: true, onSuccess: () => brand.reset('logo', 'favicon', 'remove_logo', 'remove_favicon') })}>{t('Save branding')}</Button>
                    </CardBody>
                </Card>
                </div>
            )}
            {tab === 'email' && (
                <div className="grid gap-6">
                <Card>
                    <CardHeader title={t('Outgoing email (SMTP)')} description={t('Used for hearing reminders, receipts, feedback replies and account email. Blank fields fall back to the server environment.')} actions={<Badge tone={smtp.data.mail_mailer === 'log' ? 'amber' : 'green'}>{smtp.data.mail_mailer === 'log' ? t('Writing to log only') : smtp.data.mail_mailer.toUpperCase()}</Badge>} />
                    <CardBody className="space-y-4">
                        {smtp.data.mail_mailer === 'log' && <Alert tone="warning">{t('With the log mailer, emails are written to the server log and never delivered.')}</Alert>}
                        <div className="grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
                            <Select label={t('Mailer')} value={smtp.data.mail_mailer} onChange={(e) => smtp.setData('mail_mailer', e.target.value)} options={['smtp', 'log', 'sendmail', 'ses', 'postmark', 'resend', 'mailgun', 'failover', 'roundrobin', 'array'].map((v) => ({ value: v, label: v }))} error={smtp.errors.mail_mailer} />
                            <Select label={t('Scheme')} value={smtp.data.mail_scheme} onChange={(e) => smtp.setData('mail_scheme', e.target.value)} options={[{ value: '', label: t('Automatic') }, { value: 'smtp', label: 'smtp (STARTTLS)' }, { value: 'smtps', label: 'smtps (SSL/TLS)' }]} error={smtp.errors.mail_scheme} />
                            <Input label={t('Host')} value={smtp.data.mail_host} onChange={(e) => smtp.setData('mail_host', e.target.value)} placeholder="smtp.example.com" error={smtp.errors.mail_host} />
                            <Input label={t('Port')} inputMode="numeric" value={smtp.data.mail_port} onChange={(e) => smtp.setData('mail_port', e.target.value)} placeholder="587" error={smtp.errors.mail_port} />
                            <Input label={t('Username')} autoComplete="off" value={smtp.data.mail_username} onChange={(e) => smtp.setData('mail_username', e.target.value)} error={smtp.errors.mail_username} />
                            <Input label={t('Password')} type="password" autoComplete="new-password" value={smtp.data.mail_password} onChange={(e) => smtp.setData('mail_password', e.target.value)} error={smtp.errors.mail_password} hint={savedSecret(mail.has_password)} />
                            <Input label={t('From address')} type="email" value={smtp.data.mail_from_address} onChange={(e) => smtp.setData('mail_from_address', e.target.value)} placeholder="hello@example.com" error={smtp.errors.mail_from_address} />
                            <Input label={t('From name')} value={smtp.data.mail_from_name} onChange={(e) => smtp.setData('mail_from_name', e.target.value)} error={smtp.errors.mail_from_name} />
                        </div>
                        {mail.has_password && <Checkbox label={t('Remove the saved password')} checked={smtp.data.clear_password} onChange={(e) => smtp.setData('clear_password', e.target.checked)} />}
                        <div className="flex flex-wrap items-end gap-3">
                            <Button loading={smtp.processing} onClick={() => smtp.put(route('admin.mail-settings.update'), { preserveScroll: true, onSuccess: () => smtp.reset('mail_password', 'clear_password') })}>{t('Save mail settings')}</Button>
                            <div className="ms-auto flex flex-wrap items-end gap-2">
                                <Input label={t('Send a test to')} type="email" value={testMail.data.to} onChange={(e) => testMail.setData('to', e.target.value)} error={testMail.errors.to} wrapperClassName="min-w-64" />
                                <Button variant="secondary" loading={testMail.processing} onClick={() => testMail.post(route('admin.mail-settings.test'), { preserveScroll: true })}>{t('Send test email')}</Button>
                            </div>
                        </div>
                        <p className="text-xs text-navy-500 dark:text-navy-400">{t('Save first, then send a test. The test uses the saved settings.')}</p>
                    </CardBody>
                </Card>
                </div>
            )}
            {tab === 'whatsapp' && <WhatsAppSettingsPanel whatsapp={whatsapp} test={notificationTest} />}
            {tab === 'typography' && (
                <div className="grid gap-6">
                <TypographySettings typography={typography} />
                </div>
            )}
            {tab === 'signin' && (
                <div className="grid gap-6">
                <Card>
                    <CardHeader title={t('Sign in with Google')} description={t('Adds “Continue with Google” to the sign in and sign up pages. New advocates still add their Bar Council details after Google.')}
                        actions={<Badge tone={google.configured ? 'green' : 'amber'}>{google.configured ? t('Showing on sign in') : t('Hidden')}</Badge>} />
                    <CardBody className="space-y-4">
                        <Alert tone="info">{t('In Google Cloud console, APIs & Services, Credentials: create an OAuth client ID of type Web application, add the redirect address below under Authorized redirect URIs, then paste the client ID and secret here.')}</Alert>
                        <div className="grid gap-4 sm:grid-cols-2">
                            <Select label={t('Google sign in')} value={googleForm.data.enabled} onChange={(e) => googleForm.setData('enabled', e.target.value)} options={[{ value: '1', label: t('On') }, { value: '0', label: t('Off') }]} />
                            <Input label={t('Authorized redirect URI')} value={google.redirect_url} readOnly onFocus={(e) => e.currentTarget.select()} hint={t('Copy this exactly into Google Cloud.')} />
                            <Input label={t('Client ID')} value={googleForm.data.client_id} onChange={(e) => googleForm.setData('client_id', e.target.value)} error={googleForm.errors.client_id} placeholder="1234567890-abc.apps.googleusercontent.com" />
                            <Input label={t('Client secret')} type="password" autoComplete="new-password" value={googleForm.data.client_secret} onChange={(e) => googleForm.setData('client_secret', e.target.value)} error={googleForm.errors.client_secret} hint={google.has_secret ? t('Saved. Leave blank to keep it.') : t('Not saved yet.')} />
                        </div>
                        <div className="flex flex-wrap items-center justify-between gap-3">
                            {google.has_secret ? <Checkbox label={t('Remove the saved secret')} checked={googleForm.data.clear_secret} onChange={(e) => googleForm.setData('clear_secret', e.target.checked)} /> : <span />}
                            <Button loading={googleForm.processing} onClick={() => googleForm.put(route('admin.google-settings.update'), { preserveScroll: true, onSuccess: () => googleForm.reset('client_secret', 'clear_secret') })}>{t('Save Google sign in')}</Button>
                        </div>
                    </CardBody>
                </Card>
                <GoogleCalendarCard calendar={google.calendar} />
                <Card>
                    <CardHeader title={t('Sign-in page')} description={t('The panel beside the sign-in and sign-up forms on large screens. Use a professional image, or a short looping video with no sound.')} />
                    <CardBody className="space-y-5">
                        <div className="grid gap-4 sm:grid-cols-2">
                            <Select label={t('Show the media panel')} value={media.data.enabled} onChange={(e) => media.setData('enabled', e.target.value)} options={yesNo} />
                            <Select label={t('Media type')} value={media.data.mode} onChange={(e) => media.setData('mode', e.target.value)} options={[{ value: 'image', label: t('Image') }, { value: 'video', label: t('Video (muted, looping)') }]} error={media.errors.mode} />
                            <Input label={t('Heading')} value={media.data.heading} onChange={(e) => media.setData('heading', e.target.value)} error={media.errors.heading} maxLength={90} />
                            <Input label={t('Heading in Urdu')} dir="rtl" value={media.data.heading_ur} onChange={(e) => media.setData('heading_ur', e.target.value)} error={media.errors.heading_ur} />
                            <Textarea label={t('Description')} rows={2} value={media.data.description} onChange={(e) => media.setData('description', e.target.value)} error={media.errors.description} maxLength={240} />
                            <Textarea label={t('Description in Urdu')} dir="rtl" rows={2} value={media.data.description_ur} onChange={(e) => media.setData('description_ur', e.target.value)} error={media.errors.description_ur} />
                        </div>
                        <div className="grid gap-5 md:grid-cols-3">
                            <MediaField label={t('Image')} hint={t('JPG, PNG or WebP, at least 800 × 600, up to 4 MB.')} current={authMedia.image_url} kind="image" accept="image/jpeg,image/png,image/webp" error={media.errors.image} onFile={(f) => media.setData('image', f)} remove={media.data.remove_image} onRemove={(v) => media.setData('remove_image', v)} />
                            <MediaField label={t('Video')} hint={t('MP4 or WebM, up to 20 MB. Keep it under 15 seconds, 720p and silent so it loads fast.')} current={authMedia.video_url} kind="video" accept="video/mp4,video/webm" error={media.errors.video} onFile={(f) => media.setData('video', f)} remove={media.data.remove_video} onRemove={(v) => media.setData('remove_video', v)} />
                            <MediaField label={t('Still fallback')} hint={t('Shown while the video loads, on phones, with reduced motion or data saver. Defaults to the image.')} current={authMedia.poster_url} kind="image" accept="image/jpeg,image/png,image/webp" error={media.errors.poster} onFile={(f) => media.setData('poster', f)} remove={media.data.remove_poster} onRemove={(v) => media.setData('remove_poster', v)} />
                        </div>
                        <p className="text-xs text-navy-500 dark:text-navy-400">{t('With nothing uploaded, the panel shows a real screenshot of the advocate dashboard.')}</p>
                        <Button loading={media.processing} onClick={() => media.post(route('admin.auth-media-settings.update'), { preserveScroll: true, forceFormData: true, onSuccess: () => media.reset('image', 'video', 'poster', 'remove_image', 'remove_video', 'remove_poster') })}>{t('Save sign-in page')}</Button>
                    </CardBody>
                </Card>
                </div>
            )}

            {tab === 'mobile' && (
                <div className="grid items-start gap-6 lg:grid-cols-2">
                <Card>
                    <CardHeader title={t('Mobile app')} description={t('Identity and store details for the companion iOS and Android apps. The apps read this from /api/app/config on launch.')} />
                    <CardBody className="space-y-5">
                        <div className="grid gap-4 sm:grid-cols-2">
                            <Input label={t('App name')} value={appForm.data.app_name} onChange={(e) => appForm.setData('app_name', e.target.value)} error={appForm.errors.app_name} placeholder={branding.site_name} hint={t('Shown in the app. Defaults to the site name.')} />
                            <div className="space-y-2">
                                <p className="text-sm font-medium text-navy-800 dark:text-navy-200">{t('App icon')}</p>
                                <div className="flex items-center gap-3">
                                    {mobileApp.icon_url && <img src={mobileApp.icon_url} alt="" className="size-12 rounded-xl border border-navy-100 bg-white object-cover p-0.5 dark:border-navy-700" />}
                                    <input type="file" accept="image/png,image/jpeg,image/webp" className={fileClasses} aria-label={t('App icon')} onChange={(e) => appForm.setData('icon', e.target.files?.[0] ?? null)} />
                                </div>
                                <p className="text-xs text-navy-500 dark:text-navy-400">{t('Square PNG, at least 512 × 512, up to 1 MB.')}</p>
                                {appForm.errors.icon && <p className="text-xs text-red-600">{appForm.errors.icon}</p>}
                                {mobileApp.icon_url && <Checkbox label={t('Remove the current icon')} checked={appForm.data.remove_icon} onChange={(e) => appForm.setData('remove_icon', e.target.checked)} />}
                            </div>
                        </div>

                        <div className="rounded-lg border border-navy-100 p-4 dark:border-navy-800">
                            <div className="mb-3 flex items-center justify-between gap-2">
                                <p className="text-sm font-semibold text-navy-900 dark:text-white">{t('iOS')}</p>
                                {mobileApp.ios_app_url && <Badge tone="green">{t('Linked')}</Badge>}
                            </div>
                            <div className="grid gap-4 sm:grid-cols-3">
                                <Input label={t('Current version')} value={appForm.data.ios_app_version} onChange={(e) => appForm.setData('ios_app_version', e.target.value)} error={appForm.errors.ios_app_version} placeholder="1.0.0" />
                                <Input label={t('Minimum supported')} value={appForm.data.ios_min_version} onChange={(e) => appForm.setData('ios_min_version', e.target.value)} error={appForm.errors.ios_min_version} placeholder="1.0.0" hint={t('Below this, the app asks users to update.')} />
                                <Input wrapperClassName="sm:col-span-3" label={t('App Store link')} value={appForm.data.ios_app_url} onChange={(e) => appForm.setData('ios_app_url', e.target.value)} error={appForm.errors.ios_app_url} placeholder="https://apps.apple.com/app/id..." />
                            </div>
                        </div>

                        <div className="rounded-lg border border-navy-100 p-4 dark:border-navy-800">
                            <div className="mb-3 flex items-center justify-between gap-2">
                                <p className="text-sm font-semibold text-navy-900 dark:text-white">{t('Android')}</p>
                                {appForm.data.android_app_url && <Badge tone="green">{t('Linked')}</Badge>}
                            </div>
                            <div className="grid gap-4 sm:grid-cols-3">
                                <Input label={t('Current version')} value={appForm.data.android_app_version} onChange={(e) => appForm.setData('android_app_version', e.target.value)} error={appForm.errors.android_app_version} placeholder="1.0.0" />
                                <Input label={t('Minimum supported')} value={appForm.data.android_min_version} onChange={(e) => appForm.setData('android_min_version', e.target.value)} error={appForm.errors.android_min_version} placeholder="1.0.0" hint={t('Below this, the app asks users to update.')} />
                                <Input wrapperClassName="sm:col-span-3" label={t('Play Store link')} value={appForm.data.android_app_url} onChange={(e) => appForm.setData('android_app_url', e.target.value)} error={appForm.errors.android_app_url} placeholder="https://play.google.com/store/apps/details?id=..." />
                            </div>
                        </div>

                        <div className="rounded-lg border border-navy-100 p-4 dark:border-navy-800">
                            <p className="mb-1 text-sm font-semibold text-navy-900 dark:text-white">{t('Continue with Google (apps)')}</p>
                            <p className="mb-3 text-xs text-navy-500">{t('OAuth client IDs of type iOS and Android from Google Cloud Console, in the same project as the website Google sign-in. Leave empty to hide the button in the apps.')}</p>
                            <div className="grid gap-4 sm:grid-cols-2">
                                <Input label={t('iOS client ID')} value={appForm.data.google_ios_client_id} onChange={(e) => appForm.setData('google_ios_client_id', e.target.value)} error={appForm.errors.google_ios_client_id} placeholder="1234-abc.apps.googleusercontent.com" />
                                <Input label={t('Android client ID')} value={appForm.data.google_android_client_id} onChange={(e) => appForm.setData('google_android_client_id', e.target.value)} error={appForm.errors.google_android_client_id} placeholder="1234-xyz.apps.googleusercontent.com" />
                            </div>
                        </div>

                        <div className="grid gap-4 sm:grid-cols-2">
                            <Select label={t('Force update below minimum')} value={appForm.data.app_force_update} onChange={(e) => appForm.setData('app_force_update', e.target.value)} options={yesNo} hint={t('Block older versions until the user updates.')} />
                            <Select label={t('Maintenance mode')} value={appForm.data.app_maintenance} onChange={(e) => appForm.setData('app_maintenance', e.target.value)} options={yesNo} hint={t('Show a maintenance screen in the app.')} />
                            <Textarea wrapperClassName="sm:col-span-2" label={t('Maintenance message')} rows={2} value={appForm.data.app_maintenance_message} onChange={(e) => appForm.setData('app_maintenance_message', e.target.value)} error={appForm.errors.app_maintenance_message} maxLength={255} placeholder={t('We are upgrading Wakeel Diary. Please check back shortly.')} />
                        </div>

                        <Button loading={appForm.processing} onClick={() => appForm.post(route('admin.mobile-app-settings.update'), { preserveScroll: true, forceFormData: true, onSuccess: () => appForm.reset('icon', 'remove_icon', 'fcm_credentials_json', 'clear_fcm_credentials') })}>{t('Save mobile app')}</Button>
                    </CardBody>
                </Card>

                <Card>
                    <CardHeader title={t('Push notifications')} description={t('Firebase Cloud Messaging (FCM) delivers push to the mobile apps. Enter the project and service account, then switch push on.')}
                        actions={<Badge tone={mobileApp.push_ready ? 'green' : 'amber'}>{mobileApp.push_ready ? t('Ready') : t('Not configured')}</Badge>} />
                    <CardBody className="space-y-4">
                        <Select label={t('Enable push notifications')} value={appForm.data.push_enabled} onChange={(e) => appForm.setData('push_enabled', e.target.value)} options={yesNo} />
                        <Input label={t('FCM project ID')} value={appForm.data.fcm_project_id} onChange={(e) => appForm.setData('fcm_project_id', e.target.value)} error={appForm.errors.fcm_project_id} placeholder="wakeel-diary" />
                        <Textarea label={t('Service account JSON')} rows={5} value={appForm.data.fcm_credentials_json} onChange={(e) => appForm.setData('fcm_credentials_json', e.target.value)} error={appForm.errors.fcm_credentials_json}
                            hint={mobileApp.has_fcm_credentials ? t('Saved and encrypted. Leave blank to keep it.') : t('Paste the Firebase service account JSON (Project settings → Service accounts). Stored encrypted; never shown again.')} />
                        {mobileApp.has_fcm_credentials && <Checkbox label={t('Remove the saved service account')} checked={appForm.data.clear_fcm_credentials} onChange={(e) => appForm.setData('clear_fcm_credentials', e.target.checked)} />}
                        {appForm.data.push_enabled === '1' && !mobileApp.push_ready && <Alert tone="warning">{t('Add the project ID and service account before push can be sent.')}</Alert>}
                        <p className="text-xs text-navy-500 dark:text-navy-400">{t('Each device registers its token at POST /account/device-token after sign-in; tokens are stored per user.')}</p>
                        <Button loading={appForm.processing} onClick={() => appForm.post(route('admin.mobile-app-settings.update'), { preserveScroll: true, forceFormData: true, onSuccess: () => appForm.reset('icon', 'remove_icon', 'fcm_credentials_json', 'clear_fcm_credentials') })}>{t('Save push settings')}</Button>
                    </CardBody>
                </Card>
                </div>
            )}
        </AppLayout>
    );
}

function MediaField({ label, hint, current, kind, accept, error, onFile, remove, onRemove }: { label: string; hint: string; current: string | null; kind: 'image' | 'video'; accept: string; error?: string; onFile: (file: File | null) => void; remove: boolean; onRemove: (value: boolean) => void }) {
    const t = useT();
    return (
        <div className="space-y-2">
            <p className="text-sm font-medium text-navy-800 dark:text-navy-200">{label}</p>
            {current && (kind === 'video'
                ? <video src={current} className="aspect-video w-full rounded border border-navy-100 bg-navy-950 object-cover dark:border-navy-700" muted playsInline preload="metadata" controls />
                : <img src={current} alt="" className="aspect-video w-full rounded border border-navy-100 object-cover dark:border-navy-700" />)}
            <input type="file" accept={accept} className={fileClasses} aria-label={label} onChange={(e) => onFile(e.target.files?.[0] ?? null)} />
            <p className="text-xs text-navy-500 dark:text-navy-400">{hint}</p>
            {error && <p className="text-xs text-red-600">{error}</p>}
            {current && <Checkbox label={t('Remove')} checked={remove} onChange={(e) => onRemove(e.target.checked)} />}
        </div>
    );
}

/**
 * Google Calendar + Meet (docs/Features/Google-Calendar.md): confirmed appointments go on the lawyer's own Google
 * Calendar (or the platform account) with a Meet link for online ones. Uses the Google sign-in OAuth client above.
 */
function GoogleCalendarCard({ calendar }: { calendar: GoogleCalendarSettings }) {
    const t = useT();
    const form = useForm({ enabled: calendar.enabled ? '1' : '0' });
    return (
        <Card>
            <CardHeader
                title={t('Google Calendar and Meet')}
                description={t('Confirmed appointments and consultations are added to Google Calendar, with a Google Meet link for online ones. The link goes to the client by email and WhatsApp.')}
                actions={<Badge tone={calendar.active ? 'green' : 'amber'}>{calendar.active ? t('On') : t('Off')}</Badge>}
            />
            <CardBody className="space-y-4">
                <Alert tone="info">
                    <ol className="list-decimal space-y-1 ps-4">
                        <li>{t('Uses the same Google client ID and secret as Sign in with Google above.')}</li>
                        <li>{t('In Google Cloud, APIs & Services, Library: enable the Google Calendar API in the same project.')}</li>
                        <li>{t('OAuth consent screen: add the calendar scope below and publish the app. In “Testing” mode Google stops the connection after 7 days.')}</li>
                        <li>{t('Credentials, your OAuth client: add the redirect URI below under Authorized redirect URIs.')}</li>
                        <li>{t('Each lawyer connects their own Google account in Account settings. Lawyers who have not connected use the platform account below.')}</li>
                    </ol>
                </Alert>
                {!calendar.has_credentials && <Alert tone="warning">{t('Save the Google client ID and secret above first.')}</Alert>}
                <div className="grid gap-4 sm:grid-cols-2">
                    <Select label={t('Google Calendar and Meet')} value={form.data.enabled} onChange={(e) => form.setData('enabled', e.target.value)} error={form.errors.enabled} options={[{ value: '1', label: t('On') }, { value: '0', label: t('Off') }]} />
                    <Input label={t('Authorized redirect URI')} value={calendar.redirect_url} readOnly onFocus={(e) => e.currentTarget.select()} hint={t('Add this as a second redirect URI in Google Cloud.')} />
                    <Input wrapperClassName="sm:col-span-2" label={t('Scope to add on the consent screen')} value={calendar.scope} readOnly onFocus={(e) => e.currentTarget.select()} />
                </div>
                <div className="rounded-lg border border-navy-100 p-4 dark:border-navy-800">
                    <p className="text-sm font-semibold text-navy-900 dark:text-white">{t('Platform Google account')}</p>
                    <p className="mt-1 text-xs text-navy-500">{t('Holds the events of lawyers who have not connected their own Google account; the lawyer is invited as a guest.')}</p>
                    <div className="mt-3 flex flex-wrap items-center justify-between gap-3">
                        {calendar.platform.connected
                            ? <span className="text-sm"><Badge tone="green">{t('Connected')}</Badge> <span className="ltr-nums ms-2">{calendar.platform.email}</span></span>
                            : <span className="text-sm text-navy-500">{t('Not connected')}</span>}
                        {calendar.platform.connected
                            ? <Button size="sm" variant="secondary" onClick={() => router.delete(route('admin.google-calendar.disconnect'), { preserveScroll: true })}>{t('Disconnect')}</Button>
                            : calendar.has_credentials && <a href={route('admin.google-calendar.connect')} className={buttonClasses('secondary', 'sm')}>{t('Connect platform Google account')}</a>}
                    </div>
                </div>
                <div className="flex flex-wrap items-center justify-between gap-3">
                    <span className="text-xs text-navy-500">{t('Lawyers connected: :count', { count: calendar.connected_lawyers })}</span>
                    <Button loading={form.processing} onClick={() => form.put(route('admin.google-calendar-settings.update'), { preserveScroll: true })}>{t('Save Google Calendar')}</Button>
                </div>
            </CardBody>
        </Card>
    );
}
