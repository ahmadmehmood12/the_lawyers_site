<?php

namespace App\Support\Notifications;

use App\Models\Appointment;
use App\Models\Client;
use App\Models\Hearing;
use App\Models\LegalCase;
use App\Models\Organization;
use App\Models\Payment;
use App\Models\Setting;
use App\Models\User;
use App\Notifications\PlatformNotification;
use Closure;
use Illuminate\Notifications\AnonymousNotifiable;

/**
 * The named placeholders of every notification template ({{client.name}}, {{hearing.date}} …), defined once:
 * label, description and sample value for the admin editor, and how each value is read when a real
 * notification is sent (docs/Features/Notification-Templates.md).
 *
 * Two kinds of groups:
 *  - model groups (client, lawyer, law_firm, case, hearing, appointment, payment) are read from the models a
 *    notification hands over in PlatformNotification::templateModels();
 *  - value groups (plan, invitation, support …) are read from the flat values a notification already gives in
 *    mailReplacements() ('legacy' names), so those notifications need no change.
 * recipient and platform are always available. NotificationTemplateRegistry decides which groups an event offers,
 * so the editor never shows a placeholder the event cannot fill.
 */
class NotificationPlaceholders
{
    /** Groups read from models handed over by the notification. */
    public const ModelGroups = ['client', 'lawyer', 'law_firm', 'case', 'hearing', 'appointment', 'payment'];

    /**
     * @return array<string, array{label: string, fields: array<string, array{label: string, description: string, sample: string, resolve?: Closure, legacy?: string, extra?: bool}>}>
     */
    public static function groups(): array
    {
        $date = fn ($value) => $value ? $value->translatedFormat('d M Y') : '';
        $time = fn (?string $value) => $value ? date('h:i A', strtotime($value)) : '';

        return [
            'recipient' => ['label' => __('Recipient'), 'fields' => [
                'name' => ['label' => __('Recipient name'), 'description' => __('The person this message goes to.'), 'sample' => 'Sana Malik', 'resolve' => fn (object $n) => self::recipient($n, 'name')],
                'email' => ['label' => __('Recipient email'), 'description' => __('Email address of the recipient, when known.'), 'sample' => 'sana.malik@example.com', 'resolve' => fn (object $n) => self::recipient($n, 'email')],
                'phone' => ['label' => __('Recipient phone'), 'description' => __('Phone or WhatsApp number of the recipient, when known.'), 'sample' => '0300 1234567', 'resolve' => fn (object $n) => self::recipient($n, 'phone')],
            ]],
            'platform' => ['label' => __('Platform'), 'fields' => [
                'name' => ['label' => __('Platform name'), 'description' => __('The site name from Admin, Settings, Branding.'), 'sample' => PlatformNotification::siteName(), 'resolve' => fn () => PlatformNotification::siteName()],
                'url' => ['label' => __('Platform URL'), 'description' => __('Address of the website.'), 'sample' => (string) config('app.url'), 'resolve' => fn () => (string) config('app.url')],
                'support_email' => ['label' => __('Support email'), 'description' => __('The support address from Admin, Settings.'), 'sample' => (string) (Setting::get('support_email') ?: 'support@example.com'), 'resolve' => fn () => (string) (Setting::get('support_email') ?: Setting::get('contact_email'))],
                'phone' => ['label' => __('Platform phone'), 'description' => __('Contact phone from Admin, Settings, Branding.'), 'sample' => '042 111 222 333', 'resolve' => fn () => (string) Setting::get('contact_phone')],
            ]],
            'client' => ['label' => __('Client'), 'fields' => [
                'name' => ['label' => __('Client name'), 'description' => __('The client of the case or appointment.'), 'sample' => 'Sana Malik', 'resolve' => fn ($c) => self::read($c, 'name')],
                'email' => ['label' => __('Client email'), 'description' => __('Email address recorded for the client.'), 'sample' => 'sana.malik@example.com', 'resolve' => fn ($c) => self::read($c, 'email')],
                'phone' => ['label' => __('Client phone'), 'description' => __('Phone number recorded for the client.'), 'sample' => '0300 1234567', 'resolve' => fn ($c) => self::read($c, 'phone')],
                'address' => ['label' => __('Client address'), 'description' => __('Postal address recorded for the client.'), 'sample' => '12-B Model Town, Lahore', 'resolve' => fn ($c) => self::read($c, 'address')],
            ]],
            'lawyer' => ['label' => __('Lawyer'), 'fields' => [
                'name' => ['label' => __('Lawyer name'), 'description' => __('The advocate handling the case or appointment.'), 'sample' => 'Ayesha Siddiqui', 'resolve' => fn (User $u) => $u->name],
                'email' => ['label' => __('Lawyer email'), 'description' => __('Public email of the lawyer, otherwise the account email.'), 'sample' => 'ayesha@siddiquilaw.pk', 'resolve' => fn (User $u) => $u->lawyerProfile?->public_email ?: $u->email],
                'phone' => ['label' => __('Lawyer phone'), 'description' => __('Public phone of the lawyer, otherwise the account phone.'), 'sample' => '0321 7654321', 'resolve' => fn (User $u) => $u->lawyerProfile?->public_phone ?: $u->phone],
                'enrollment_number' => ['label' => __('Lawyer registration number'), 'description' => __('Bar enrollment number from the lawyer profile.'), 'sample' => 'LHC/2015/4821', 'resolve' => fn (User $u) => $u->lawyerProfile?->enrollment_number],
                'chamber_address' => ['label' => __('Chamber address'), 'description' => __('Chamber address from the lawyer profile.'), 'sample' => 'Chamber 14, Lahore High Court Bar', 'resolve' => fn (User $u) => $u->lawyerProfile?->chamber_address],
            ]],
            'law_firm' => ['label' => __('Law firm'), 'fields' => [
                'name' => ['label' => __('Law firm name'), 'description' => __('The chambers or law firm.'), 'sample' => 'Siddiqui & Co. Advocates', 'resolve' => fn (Organization $o) => $o->name],
                'email' => ['label' => __('Law firm email'), 'description' => __('Email of the chambers or law firm.'), 'sample' => 'office@siddiquilaw.pk', 'resolve' => fn (Organization $o) => $o->email],
                'phone' => ['label' => __('Law firm phone'), 'description' => __('Phone of the chambers or law firm.'), 'sample' => '042 3576 1122', 'resolve' => fn (Organization $o) => $o->phone],
                'address' => ['label' => __('Law firm address'), 'description' => __('Address of the chambers or law firm.'), 'sample' => '5 Fane Road, Lahore', 'resolve' => fn (Organization $o) => $o->address],
            ]],
            'case' => ['label' => __('Case'), 'fields' => [
                'case_number' => ['label' => __('Case number'), 'description' => __('Court case number, otherwise the internal reference.'), 'sample' => 'C.S. 1874/2026', 'resolve' => fn (LegalCase $c) => $c->case_number ?: $c->reference],
                'title' => ['label' => __('Case title'), 'description' => __('Title of the case.'), 'sample' => 'Sana Malik vs. Kamran Javed', 'resolve' => fn (LegalCase $c) => $c->title],
                'court' => ['label' => __('Case court'), 'description' => __('Court the case is filed in.'), 'sample' => 'Family Courts Lahore', 'resolve' => fn (LegalCase $c) => $c->court?->name],
                'judge' => ['label' => __('Case judge'), 'description' => __('Judge of the case.'), 'sample' => 'Senior Civil Judge (Family)', 'resolve' => fn (LegalCase $c) => $c->judge?->name ?: $c->judge_name],
                'status' => ['label' => __('Case status'), 'description' => __('Current status of the case.'), 'sample' => __('Active'), 'resolve' => fn (LegalCase $c) => self::label($c->status)],
                'stage' => ['label' => __('Case stage'), 'description' => __('Current stage, e.g. evidence or arguments.'), 'sample' => __('Evidence'), 'resolve' => fn (LegalCase $c) => self::label($c->stage)],
            ]],
            'hearing' => ['label' => __('Hearing'), 'fields' => [
                'date' => ['label' => __('Hearing date'), 'description' => __('Date of the hearing.'), 'sample' => now()->addDay()->translatedFormat('d M Y'), 'resolve' => fn (Hearing $h) => $date($h->hearing_date)],
                'time' => ['label' => __('Hearing time'), 'description' => __('Time of the hearing, when fixed.'), 'sample' => '10:00 AM', 'resolve' => fn (Hearing $h) => $time($h->hearing_time)],
                'court' => ['label' => __('Hearing court'), 'description' => __('Court of the hearing.'), 'sample' => 'Family Courts Lahore', 'resolve' => fn (Hearing $h) => $h->court?->name ?? $h->legalCase?->court?->name],
                'judge' => ['label' => __('Hearing judge'), 'description' => __('Judge hearing the matter.'), 'sample' => 'Senior Civil Judge (Family)', 'resolve' => fn (Hearing $h) => $h->judge?->name ?: $h->judge_name],
                'courtroom' => ['label' => __('Court room'), 'description' => __('Court room number, when recorded.'), 'sample' => '7', 'resolve' => fn (Hearing $h) => $h->courtroom],
                'purpose' => ['label' => __('Hearing purpose'), 'description' => __('Purpose, e.g. evidence or arguments.'), 'sample' => __('Evidence'), 'resolve' => fn (Hearing $h) => self::label($h->purpose)],
                'next_date' => ['label' => __('Next hearing date'), 'description' => __('Next date fixed after this hearing, when recorded.'), 'sample' => now()->addDays(15)->translatedFormat('d M Y'), 'resolve' => fn (Hearing $h) => $date($h->next_hearing_date)],
            ]],
            'appointment' => ['label' => __('Appointment'), 'fields' => [
                'date' => ['label' => __('Appointment date'), 'description' => __('Date of the appointment.'), 'sample' => now()->addDay()->translatedFormat('d M Y'), 'resolve' => fn (Appointment $a) => $date($a->starts_at)],
                'time' => ['label' => __('Appointment time'), 'description' => __('Start time of the appointment.'), 'sample' => '05:30 PM', 'resolve' => fn (Appointment $a) => $a->starts_at?->format('h:i A')],
                'date_time' => ['label' => __('Appointment date and time'), 'description' => __('Date and start time together.'), 'sample' => now()->addDay()->format('d M Y').', 05:30 PM', 'resolve' => fn (Appointment $a) => $a->starts_at?->format('d M Y, h:i A')],
                'with' => ['label' => __('Other party'), 'description' => __('The lawyer when the message goes to the client, the client when it goes to the lawyer.'), 'sample' => 'Ayesha Siddiqui', 'extra' => true],
                'when_where' => ['label' => __('Date, time and place'), 'description' => __('Date and time followed by the Meet link or chamber address.'), 'sample' => now()->addDay()->format('d M Y').', 05:30 PM · '.__('In person at :address', ['address' => 'Chamber 14, Lahore High Court Bar']), 'resolve' => fn (Appointment $a) => $a->starts_at?->format('d M Y, h:i A').' · '.$a->whereLabel()],
                'status' => ['label' => __('Appointment status'), 'description' => __('Requested, confirmed, cancelled …'), 'sample' => __('Confirmed'), 'resolve' => fn (Appointment $a) => self::label($a->status)],
                'mode' => ['label' => __('Online or in person'), 'description' => __('How the appointment takes place.'), 'sample' => __('Online'), 'resolve' => fn (Appointment $a) => $a->isOnline() ? __('Online') : __('In person')],
                'where' => ['label' => __('Where (link or address)'), 'description' => __('The Google Meet link for online appointments, the chamber address for in-person ones.'), 'sample' => __('Online, join: :link', ['link' => 'https://meet.google.com/abc-defg-hij']), 'resolve' => fn (Appointment $a) => $a->whereLabel()],
                'meeting_link' => ['label' => __('Meeting link'), 'description' => __('Google Meet or other meeting link, when set.'), 'sample' => 'https://meet.google.com/abc-defg-hij', 'resolve' => fn (Appointment $a) => $a->meeting_link],
                'chamber_address' => ['label' => __('Chamber address'), 'description' => __('Where in-person appointments take place.'), 'sample' => 'Chamber 14, Lahore High Court Bar', 'resolve' => fn (Appointment $a) => $a->chamberAddress()],
                'fee' => ['label' => __('Consultation fee'), 'description' => __('Fee of the appointment, when set.'), 'sample' => 'PKR 5,000', 'resolve' => fn (Appointment $a) => $a->fee ? 'PKR '.number_format((float) $a->fee) : ''],
            ]],
            'payment' => ['label' => __('Payment'), 'fields' => [
                'amount' => ['label' => __('Amount paid'), 'description' => __('Amount of the payment.'), 'sample' => 'PKR 25,000', 'resolve' => fn (Payment $p) => 'PKR '.number_format((float) $p->amount)],
                'receipt_number' => ['label' => __('Receipt number'), 'description' => __('Number of the receipt issued.'), 'sample' => 'RCPT-2026-00418', 'resolve' => fn (Payment $p) => $p->receipt_number],
                'date' => ['label' => __('Payment date'), 'description' => __('Date the payment was received.'), 'sample' => now()->translatedFormat('d M Y'), 'resolve' => fn (Payment $p) => $date($p->paid_on)],
                'method' => ['label' => __('Payment method'), 'description' => __('Cash, bank transfer, cheque …'), 'sample' => __('Bank transfer'), 'resolve' => fn (Payment $p) => self::label($p->method)],
            ]],
            'message' => ['label' => __('Message'), 'fields' => [
                'sender' => ['label' => __('Sender'), 'description' => __('Who sent the chat message.'), 'sample' => 'Ayesha Siddiqui', 'legacy' => 'sender'],
            ]],
            'cause_list' => ['label' => __('Cause list'), 'fields' => [
                'date' => ['label' => __('Cause list date'), 'description' => __('The day the cause list is for.'), 'sample' => now()->translatedFormat('D d M Y'), 'legacy' => 'date'],
                'summary' => ['label' => __('Cause list summary'), 'description' => __('For example "4 hearings in 3 courts, 1 appointment".'), 'sample' => '4 hearings in 3 courts, 1 appointment', 'legacy' => 'count'],
            ]],
            'plan' => ['label' => __('Plan'), 'fields' => [
                'name' => ['label' => __('Plan name'), 'description' => __('The subscription plan.'), 'sample' => 'Professional', 'legacy' => 'plan'],
                'previous' => ['label' => __('Previous plan'), 'description' => __('The plan before the change.'), 'sample' => 'Basic', 'legacy' => 'previous_plan'],
                'amount' => ['label' => __('Plan amount'), 'description' => __('Amount of the plan payment.'), 'sample' => 'PKR 3,500', 'legacy' => 'amount'],
                'date' => ['label' => __('Plan date'), 'description' => __('Start, renewal or end date, depending on the message.'), 'sample' => now()->addMonth()->translatedFormat('d M Y'), 'legacy' => 'date'],
                'reason' => ['label' => __('Reason'), 'description' => __('Why the payment was not confirmed.'), 'sample' => __('The transaction ID did not match.'), 'legacy' => 'reason'],
            ]],
            'invitation' => ['label' => __('Invitation'), 'fields' => [
                'firm' => ['label' => __('Inviting firm'), 'description' => __('The chambers or firm that sent the invitation.'), 'sample' => 'Siddiqui & Co. Advocates', 'legacy' => 'firm'],
                'inviter' => ['label' => __('Invited by'), 'description' => __('Who sent the invitation.'), 'sample' => 'Ayesha Siddiqui', 'legacy' => 'inviter'],
                'lawyer' => ['label' => __('Lawyer'), 'description' => __('The lawyer who invited the client.'), 'sample' => 'Ayesha Siddiqui', 'legacy' => 'lawyer'],
                'role' => ['label' => __('Role'), 'description' => __('Role offered in the firm.'), 'sample' => __('Associate'), 'legacy' => 'role'],
                'expires' => ['label' => __('Invitation expiry'), 'description' => __('Date the invitation expires.'), 'sample' => now()->addDays(7)->translatedFormat('d M Y'), 'legacy' => 'date'],
            ]],
            'support' => ['label' => __('Support message'), 'fields' => [
                'reference' => ['label' => __('Reference number'), 'description' => __('Reference of the feedback or contact message.'), 'sample' => 'FB-2026-00012', 'legacy' => 'reference'],
                'subject' => ['label' => __('Message subject'), 'description' => __('Subject the sender wrote.'), 'sample' => __('Question about my booking'), 'legacy' => 'subject'],
            ]],
            'code' => ['label' => __('Security code'), 'fields' => [
                'code' => ['label' => __('Code'), 'description' => __('The one-time code.'), 'sample' => '482913', 'legacy' => 'code'],
                'minutes' => ['label' => __('Valid for (minutes)'), 'description' => __('How long the code works.'), 'sample' => '10', 'legacy' => 'minutes'],
            ]],
            'article' => ['label' => __('Article'), 'fields' => [
                'title' => ['label' => __('Article title'), 'description' => __('Title of the article.'), 'sample' => __('Khula in Pakistan: a practical guide'), 'legacy' => 'title'],
                'reason' => ['label' => __('Reason'), 'description' => __('Why the article was sent back.'), 'sample' => __('Please add references.'), 'legacy' => 'reason'],
            ]],
            'review' => ['label' => __('Review'), 'fields' => [
                'rating' => ['label' => __('Rating'), 'description' => __('Stars given, out of 5.'), 'sample' => '5', 'legacy' => 'rating'],
                'client' => ['label' => __('Reviewer'), 'description' => __('Name of the client who wrote the review.'), 'sample' => 'Sana Malik', 'legacy' => 'client'],
            ]],
            'profile' => ['label' => __('Lawyer profile'), 'fields' => [
                'url' => ['label' => __('Profile link'), 'description' => __('Public link of the verified profile.'), 'sample' => url('/lawyers/ayesha-siddiqui'), 'legacy' => 'profile'],
                'date' => ['label' => __('Verified on'), 'description' => __('Date the profile was verified.'), 'sample' => now()->translatedFormat('d M Y'), 'legacy' => 'date'],
            ]],
        ];
    }

    /**
     * The picker data for a list of groups.
     *
     * @param  list<string>  $groups
     * @return list<array{key: string, label: string, fields: list<array{key: string, label: string, description: string, sample: string}>}>
     */
    public static function catalog(array $groups): array
    {
        $all = self::groups();

        return collect($groups)->filter(fn ($g) => isset($all[$g]))->map(fn ($g) => [
            'key' => $g,
            'label' => $all[$g]['label'],
            'fields' => collect($all[$g]['fields'])->map(fn ($f, $name) => ['key' => $g.'.'.$name, 'label' => $f['label'], 'description' => $f['description'], 'sample' => (string) $f['sample']])->values()->all(),
        ])->values()->all();
    }

    /**
     * Sample values for previews.
     *
     * @param  list<string>  $groups
     * @return array<string, string>
     */
    public static function samples(array $groups): array
    {
        return collect(self::catalog($groups))->flatMap(fn ($g) => collect($g['fields'])->mapWithKeys(fn ($f) => [$f['key'] => $f['sample']]))->all();
    }

    /**
     * Real values for a notification: recipient and platform always, model groups for the models handed over,
     * value groups for the legacy flat values present. A value that cannot be read is an empty string.
     *
     * @param  array<string, mixed>  $models  keys from self::ModelGroups
     * @param  array<string, string|int|null>  $legacy  PlatformNotification::mailReplacements()
     * @param  array<string, string|null>  $extra  values only the notification knows (fields marked 'extra')
     * @return array<string, string>
     */
    public static function resolve(array $models, object $notifiable, array $legacy = [], array $extra = []): array
    {
        $values = [];

        foreach (self::groups() as $group => $spec) {
            foreach ($spec['fields'] as $name => $field) {
                $key = $group.'.'.$name;

                if (in_array($group, ['recipient', 'platform'], true)) {
                    $values[$key] = self::safely(fn () => ($field['resolve'])($notifiable));
                } elseif (isset($field['resolve']) && isset($models[$group])) {
                    $values[$key] = self::safely(fn () => ($field['resolve'])($models[$group]));
                } elseif (isset($field['legacy']) && array_key_exists($field['legacy'], $legacy)) {
                    $values[$key] = (string) $legacy[$field['legacy']];
                } elseif (! empty($field['extra']) && array_key_exists($key, $extra)) {
                    $values[$key] = trim((string) $extra[$key]);
                }
            }
        }

        return $values;
    }

    private static function safely(Closure $read): string
    {
        try {
            return trim((string) ($read() ?? ''));
        } catch (\Throwable) {
            return '';
        }
    }

    /** A value from a model or a plain array (appointment contacts without a client record). */
    private static function read(mixed $source, string $key): ?string
    {
        return match (true) {
            is_array($source) => $source[$key] ?? null,
            $source instanceof Client, is_object($source) => $source->{$key} ?? null,
            default => null,
        };
    }

    private static function label(mixed $value): string
    {
        return match (true) {
            $value instanceof \BackedEnum && method_exists($value, 'label') => (string) $value->label(),
            $value instanceof \BackedEnum => (string) $value->value,
            default => (string) ($value ?? ''),
        };
    }

    private static function recipient(object $notifiable, string $field): string
    {
        if ($notifiable instanceof AnonymousNotifiable) {
            $mail = $notifiable->routeNotificationFor('mail');

            return (string) match ($field) {
                'name' => is_array($mail) ? (array_values($mail)[0] ?? '') : '',
                'email' => is_array($mail) ? (array_key_first($mail) ?? '') : (string) $mail,
                default => $notifiable->routeNotificationFor('whatsapp') ?? '',
            };
        }

        return (string) ($notifiable->{$field} ?? '');
    }
}
