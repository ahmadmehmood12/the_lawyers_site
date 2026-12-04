import { router } from '@inertiajs/react';
import { Bell, Mail, MessageCircle, Send, Smartphone } from 'lucide-react';
import { useState, type ReactNode } from 'react';
import { Alert, Badge, Button, Card, CardBody, CardHeader, Checkbox, Input } from '@/Components/ui';
import { useT } from '@/lib/i18n';

export type NotificationTestInfo = {
    email: string;
    phone: string;
    has_device: boolean;
    device_platform: string | null;
    push_on: boolean;
    whatsapp_ready: boolean;
    whatsapp_provider: string;
    mailer: string;
    templates: { id: number; label: string }[];
};

type Channel = 'in_app' | 'email' | 'push' | 'whatsapp';
type Result = { channel: Channel; status: 'sent' | 'skipped' | 'failed'; message: string };

/**
 * Admin "Test all notifications" (PlatformController::sendNotificationTest, NotificationTester). One click
 * sends one test per ticked channel right away and shows what happened to each.
 * Guide: docs/Features/Notifications-Guide.md#testing.
 */
export function NotificationTestPanel({ info }: { info: NotificationTestInfo }) {
    const t = useT();
    const [channels, setChannels] = useState<Channel[]>(['in_app', 'email', 'push', 'whatsapp']);
    const [email, setEmail] = useState(info.email);
    const [phone, setPhone] = useState(info.phone);
    const [errors, setErrors] = useState<Record<string, string>>({});
    const [results, setResults] = useState<Result[] | null>(null);
    const [sending, setSending] = useState(false);

    const rows: { key: Channel; label: string; icon: ReactNode; note: string; ready: boolean }[] = [
        { key: 'in_app', label: t('In-app (bell)'), icon: <Bell className="size-4" />, note: t('To your own account: the bell on the website and the list in the mobile app.'), ready: true },
        { key: 'email', label: t('Email'), icon: <Mail className="size-4" />, note: info.mailer === 'log' ? t('The mailer is “log”: the email is written to the server log, not delivered.') : t('In the branded email layout, through the saved mail settings.'), ready: info.mailer !== 'log' },
        { key: 'push', label: t('Mobile push'), icon: <Smartphone className="size-4" />, note: info.has_device ? (info.push_on ? t('To your phone (:platform).', { platform: info.device_platform ?? t('mobile') }) : t('Push is off or Firebase is not saved (Settings, Mobile app).')) : t('No phone registered: sign in to the mobile app with this account first.'), ready: info.push_on },
        { key: 'whatsapp', label: 'WhatsApp', icon: <MessageCircle className="size-4" />, note: info.whatsapp_ready ? t('Through the active provider (:provider).', { provider: info.whatsapp_provider }) : t('The active provider is not configured or WhatsApp is off.'), ready: info.whatsapp_ready },
    ];
    const toggle = (key: Channel, on: boolean) => setChannels((list) => (on ? [...list, key] : list.filter((c) => c !== key)));
    const send = () => router.post(route('admin.notifications.test'), { channels, email, phone }, {
        preserveScroll: true,
        onStart: () => { setSending(true); setResults(null); setErrors({}); },
        onFlash: (flash) => setResults((flash.notification_test as Result[] | undefined) ?? null),
        onError: (e) => setErrors(e),
        onFinish: () => setSending(false),
    });
    const label = (key: Channel) => rows.find((r) => r.key === key)?.label ?? key;
    const tone = { sent: 'green', skipped: 'amber', failed: 'red' } as const;

    return (
        <Card>
            <CardHeader title={t('Test all notifications')} description={t('Sends one test message on every ticked channel, right now (not queued), and shows the result of each. Use it after saving settings.')} />
            <CardBody className="space-y-4">
                <ul className="divide-y divide-navy-100 rounded-lg border border-navy-100 dark:divide-navy-800 dark:border-navy-800">
                    {rows.map((row) => (
                        <li key={row.key} className="flex items-start gap-3 px-4 py-3">
                            <Checkbox label={<span className="inline-flex items-center gap-2 font-medium">{row.icon}{row.label}</span>} checked={channels.includes(row.key)} onChange={(e) => toggle(row.key, e.target.checked)} />
                            <span className="ms-auto max-w-md text-end text-xs text-navy-500 dark:text-navy-400">{row.note}</span>
                            <Badge tone={row.ready ? 'green' : 'amber'}>{row.ready ? t('Ready') : t('Check')}</Badge>
                        </li>
                    ))}
                </ul>
                <div className="grid gap-4 sm:grid-cols-2">
                    <Input label={t('Test email to')} type="email" value={email} onChange={(e) => setEmail(e.target.value)} error={errors.email} disabled={!channels.includes('email')} />
                    <Input label={t('Test WhatsApp to')} inputMode="tel" value={phone} onChange={(e) => setPhone(e.target.value)} error={errors.phone} disabled={!channels.includes('whatsapp')} placeholder="923001234567" hint={t('With the country code. 03001234567 is read as +92 300 1234567.')} />
                </div>
                {errors.channels && <p className="text-sm text-red-600">{errors.channels}</p>}
                <Button icon={<Send className="size-4" />} loading={sending} disabled={channels.length === 0} onClick={send}>{t('Send test to all ticked channels')}</Button>
                {results && results.length > 0 && (
                    <Alert tone={results.some((r) => r.status === 'failed') ? 'warning' : 'success'} title={t('Test results')}>
                        <ul className="mt-2 space-y-2">
                            {results.map((r) => (
                                <li key={r.channel} className="flex flex-wrap items-start gap-2 text-sm">
                                    <Badge tone={tone[r.status]}>{label(r.channel)}: {t(r.status.charAt(0).toUpperCase() + r.status.slice(1))}</Badge>
                                    <span className="min-w-0 flex-1">{r.message}</span>
                                </li>
                            ))}
                        </ul>
                    </Alert>
                )}
            </CardBody>
        </Card>
    );
}
