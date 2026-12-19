import { router, useForm } from '@inertiajs/react';
import { useState } from 'react';
import { Alert, Badge, Button, Card, CardBody, CardHeader, Checkbox, Input, Select } from '@/Components/ui';
import { useT } from '@/lib/i18n';

export type GoogleAnalyticsSettings = {
    enabled: boolean;
    measurement_id: string;
    track_signed_in: boolean;
    track_admin: boolean;
    send_user_id: boolean;
    respect_dnt: boolean;
    debug: boolean;
    app_enabled: boolean;
    app_measurement_id: string;
    has_api_secret: boolean;
    web_active: boolean;
    app_active: boolean;
    queue: string;
    events: string[];
};

const flag = (value: boolean) => (value ? '1' : '0');

/**
 * Admin, Settings, Google Analytics (docs/Features/Google-Analytics.md): the GA4 web stream for the website
 * (gtag.js) and the Measurement Protocol secret the server uses for the mobile app's events.
 */
export function GoogleAnalyticsSettingsPanel({ settings }: { settings: GoogleAnalyticsSettings }) {
    const t = useT();
    const [testing, setTesting] = useState(false);
    const form = useForm({
        enabled: flag(settings.enabled),
        measurement_id: settings.measurement_id,
        track_signed_in: flag(settings.track_signed_in),
        track_admin: flag(settings.track_admin),
        send_user_id: flag(settings.send_user_id),
        respect_dnt: flag(settings.respect_dnt),
        debug: flag(settings.debug),
        app_enabled: flag(settings.app_enabled),
        app_measurement_id: settings.app_measurement_id,
        api_secret: '',
        clear_api_secret: false,
    });
    const yesNo = [{ value: '1', label: t('Yes') }, { value: '0', label: t('No') }];
    const onOff = [{ value: '1', label: t('On') }, { value: '0', label: t('Off') }];
    const save = () => form.put(route('admin.google-analytics-settings.update'), { preserveScroll: true, onSuccess: () => form.reset('api_secret', 'clear_api_secret') });
    const sendTest = () => router.post(route('admin.google-analytics-settings.test'), {}, { preserveScroll: true, onStart: () => setTesting(true), onFinish: () => setTesting(false) });

    return (
        <div className="grid items-start gap-6 lg:grid-cols-2">
            <Card>
                <CardHeader
                    title={t('Google Analytics: website')}
                    description={t('Loads Google Analytics 4 (gtag.js) on every page and sends page views, searches, sign-ups, leads and actions. No names, emails, phone numbers or case details are sent.')}
                    actions={<Badge tone={settings.web_active ? 'green' : 'amber'}>{settings.web_active ? t('Tracking') : t('Off')}</Badge>}
                />
                <CardBody className="space-y-4">
                    <Alert tone="info">
                        <ol className="list-decimal space-y-1 ps-4">
                            <li>{t('In Google Analytics, Admin, create a GA4 property (time zone Pakistan, currency PKR).')}</li>
                            <li>{t('Admin, Data streams, Add stream, Web: enter the site address. Copy its Measurement ID (G-…) here.')}</li>
                            <li>{t('Open the stream, Enhanced measurement, Show advanced settings, and switch off “Page changes based on browser history events”: this site sends its own page views, so leaving it on counts pages twice.')}</li>
                            <li>{t('Admin, Events: mark sign_up and generate_lead as key events.')}</li>
                        </ol>
                    </Alert>
                    <div className="grid gap-4 sm:grid-cols-2">
                        <Select label={t('Google Analytics')} value={form.data.enabled} onChange={(e) => form.setData('enabled', e.target.value)} options={onOff} error={form.errors.enabled} />
                        <Input label={t('Measurement ID')} value={form.data.measurement_id} onChange={(e) => form.setData('measurement_id', e.target.value)} placeholder="G-ABC123XYZ9" error={form.errors.measurement_id} />
                        <Select label={t('Track signed-in areas')} value={form.data.track_signed_in} onChange={(e) => form.setData('track_signed_in', e.target.value)} options={yesNo} hint={t('Workspace, client portal and account pages. Sign-ups and leads are always tracked.')} />
                        <Select label={t('Track the admin panel')} value={form.data.track_admin} onChange={(e) => form.setData('track_admin', e.target.value)} options={yesNo} hint={t('Usually off, so staff visits do not mix with users.')} />
                        <Select label={t('Send a pseudonymous user ID')} value={form.data.send_user_id} onChange={(e) => form.setData('send_user_id', e.target.value)} options={yesNo} hint={t('A one-way code, not the email or name. Links one person’s phone and computer in GA.')} />
                        <Select label={t('Respect Do Not Track')} value={form.data.respect_dnt} onChange={(e) => form.setData('respect_dnt', e.target.value)} options={yesNo} hint={t('Browsers that send Do Not Track or Global Privacy Control are not tracked.')} />
                        <Select label={t('Debug mode')} value={form.data.debug} onChange={(e) => form.setData('debug', e.target.value)} options={yesNo} hint={t('Shows events live in Admin, DebugView. Switch off after testing.')} />
                    </div>
                    <Button loading={form.processing} onClick={save}>{t('Save Google Analytics')}</Button>
                </CardBody>
            </Card>

            <Card>
                <CardHeader
                    title={t('Google Analytics: mobile app')}
                    description={t('The apps send screen views to this server, and the server forwards them and every action (bookings, cases, sign-ups) to Google Analytics through the Measurement Protocol. The secret never ships inside the app.')}
                    actions={<Badge tone={settings.app_active ? 'green' : 'amber'}>{settings.app_active ? t('Tracking') : t('Off')}</Badge>}
                />
                <CardBody className="space-y-4">
                    <Alert tone="info">
                        <ol className="list-decimal space-y-1 ps-4">
                            <li>{t('Recommended: add a second Web data stream named “Mobile app” and use its Measurement ID below, so app traffic is reported separately. Leave it empty to use the website stream.')}</li>
                            <li>{t('Open that stream, Measurement Protocol API secrets, Create, and paste the secret value here.')}</li>
                            <li>{t('Events are sent by the queue worker. Without a running worker nothing reaches Google.')}</li>
                        </ol>
                    </Alert>
                    <div className="grid gap-4 sm:grid-cols-2">
                        <Select label={t('Track the mobile app')} value={form.data.app_enabled} onChange={(e) => form.setData('app_enabled', e.target.value)} options={onOff} error={form.errors.app_enabled} />
                        <Input label={t('App measurement ID')} value={form.data.app_measurement_id} onChange={(e) => form.setData('app_measurement_id', e.target.value)} placeholder={form.data.measurement_id || 'G-ABC123XYZ9'} error={form.errors.app_measurement_id} hint={t('Optional. Empty = the website ID.')} />
                        <Input wrapperClassName="sm:col-span-2" label={t('Measurement Protocol API secret')} type="password" autoComplete="new-password" value={form.data.api_secret} onChange={(e) => form.setData('api_secret', e.target.value)} error={form.errors.api_secret} hint={settings.has_api_secret ? t('Saved and encrypted. Leave blank to keep it.') : t('Not saved yet.')} />
                    </div>
                    {settings.has_api_secret && <Checkbox label={t('Remove the saved secret')} checked={form.data.clear_api_secret} onChange={(e) => form.setData('clear_api_secret', e.target.checked)} />}
                    {settings.queue === 'sync' && <Alert tone="warning">{t('The queue runs in sync mode, so every app event waits for Google during the request. Use the database queue with a worker in production.')}</Alert>}
                    <div className="flex flex-wrap items-center justify-between gap-3">
                        <Button loading={form.processing} onClick={save}>{t('Save Google Analytics')}</Button>
                        <Button variant="secondary" loading={testing} disabled={!settings.has_api_secret} onClick={sendTest}>{t('Send test event')}</Button>
                    </div>
                    <p className="text-xs text-navy-500 dark:text-navy-400">{t('Save first, then send a test. It appears in Google Analytics, Admin, DebugView within a minute.')}</p>
                </CardBody>
            </Card>

            <Card className="lg:col-span-2">
                <CardHeader title={t('Events sent')} description={t('Besides page_view, search, contact_click and the profile views, a successful action sends one of these events. Other successful forms send action_complete with the form’s name.')} />
                <CardBody>
                    <div className="flex flex-wrap gap-2">
                        {['sign_up', 'login', ...settings.events.filter((name) => !['sign_up', 'login'].includes(name))].map((name) => (
                            <Badge key={name} tone={['sign_up', 'generate_lead'].includes(name) ? 'green' : 'neutral'}>
                                <span className="ltr-nums font-mono text-xs">{name}</span>
                            </Badge>
                        ))}
                    </div>
                    <p className="mt-3 text-xs text-navy-500 dark:text-navy-400">{t('The list lives in config/analytics.php (google.events). Green = suggested key events.')}</p>
                </CardBody>
            </Card>
        </div>
    );
}
