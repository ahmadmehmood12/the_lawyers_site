<?php

namespace App\Support\Notifications;

/**
 * Every notification event an admin can write templates for (Admin, Notifications; docs/Features/Notification-Templates.md):
 * its label, description, the channels it really sends on, the placeholder groups it can fill, and (for WhatsApp
 * templates that were approved in the old numbered form) which placeholder each {{1}}, {{2}} … stood for.
 *
 * Keys match the notification classes: email = PlatformNotification::mailTemplateKey(), WhatsApp =
 * whatsAppTemplate()['key'], in-app and push = PlatformNotification::appTemplateKey().
 */
class NotificationTemplateRegistry
{
    public const Channels = ['email', 'whatsapp', 'push', 'in_app'];

    /**
     * @return array<string, array{label: string, group: string, description: string, channels: list<string>, groups: list<string>, whatsapp_order?: list<string>}>
     */
    public static function all(): array
    {
        $all = ['email', 'whatsapp', 'push', 'in_app'];
        $app = ['email', 'push', 'in_app'];
        $account = ['email', 'in_app'];
        $appointment = ['recipient', 'platform', 'appointment', 'lawyer', 'client', 'law_firm'];
        $hearing = ['recipient', 'platform', 'hearing', 'case', 'lawyer', 'client', 'law_firm'];
        $appointmentOrder = ['recipient.name', 'appointment.with', 'appointment.date_time', 'appointment.where'];
        $hearingOrder = ['recipient.name', 'case.title', 'hearing.date', 'hearing.time', 'hearing.court'];
        $appointments = __('Appointments');
        $diary = __('Court diary');

        return [
            'appointment_requested' => ['label' => __('Consultation request (to lawyer)'), 'group' => $appointments, 'description' => __('A client books a consultation; sent to the lawyer.'), 'channels' => $all, 'groups' => $appointment, 'whatsapp_order' => $appointmentOrder],
            'appointment_booked' => ['label' => __('Request received (to client)'), 'group' => $appointments, 'description' => __('Receipt to the client after booking.'), 'channels' => $all, 'groups' => $appointment, 'whatsapp_order' => $appointmentOrder],
            'appointment_confirmed' => ['label' => __('Appointment accepted'), 'group' => $appointments, 'description' => __('The lawyer accepts or adds a confirmed booking; carries the Meet link or chamber address.'), 'channels' => $all, 'groups' => $appointment, 'whatsapp_order' => $appointmentOrder],
            'appointment_declined' => ['label' => __('Appointment declined'), 'group' => $appointments, 'description' => __('The lawyer declines a request.'), 'channels' => $all, 'groups' => $appointment, 'whatsapp_order' => $appointmentOrder],
            'appointment_rescheduled' => ['label' => __('Appointment rescheduled'), 'group' => $appointments, 'description' => __('The lawyer moves an appointment to a new time.'), 'channels' => $all, 'groups' => $appointment, 'whatsapp_order' => $appointmentOrder],
            'appointment_reschedule_requested' => ['label' => __('New time requested by client'), 'group' => $appointments, 'description' => __('The client asks for another time.'), 'channels' => $all, 'groups' => $appointment, 'whatsapp_order' => $appointmentOrder],
            'appointment_cancelled' => ['label' => __('Appointment cancelled'), 'group' => $appointments, 'description' => __('Either side cancels; sent to both.'), 'channels' => $all, 'groups' => $appointment, 'whatsapp_order' => $appointmentOrder],
            'appointment_completed' => ['label' => __('Appointment completed'), 'group' => $appointments, 'description' => __('The appointment is marked completed.'), 'channels' => $all, 'groups' => $appointment, 'whatsapp_order' => $appointmentOrder],
            'appointment_no_show' => ['label' => __('Appointment missed'), 'group' => $appointments, 'description' => __('The appointment is marked as missed.'), 'channels' => $all, 'groups' => $appointment, 'whatsapp_order' => $appointmentOrder],
            'appointment_reminder' => ['label' => __('Appointment reminder'), 'group' => $appointments, 'description' => __('Client: 7 PM the day before and 7 AM on the day. Lawyer: 7 AM the day before.'), 'channels' => $all, 'groups' => $appointment, 'whatsapp_order' => ['recipient.name', 'lawyer.name', 'appointment.when_where']],

            'hearing_reminder' => ['label' => __('Hearing reminder (to lawyer)'), 'group' => $diary, 'description' => __('7 AM, at the days before set per firm; carries the case file PDF.'), 'channels' => $all, 'groups' => $hearing, 'whatsapp_order' => $hearingOrder],
            'hearing_reminder_client' => ['label' => __('Hearing reminder (to client)'), 'group' => $diary, 'description' => __('7 PM the day before and 7 AM on the day; asks the client to confirm and be on time.'), 'channels' => $all, 'groups' => $hearing, 'whatsapp_order' => $hearingOrder],
            'daily_cause_list' => ['label' => __('Daily cause list (to lawyer)'), 'group' => $diary, 'description' => __('7 AM: the day\'s hearings and appointments with the diary-page PDF.'), 'channels' => $all, 'groups' => ['recipient', 'platform', 'cause_list'], 'whatsapp_order' => ['recipient.name', 'cause_list.date', 'cause_list.summary']],
            'hearing_update' => ['label' => __('Hearing scheduled, moved or cancelled (email)'), 'group' => $diary, 'description' => __('One email for all three changes; the details table says what changed.'), 'channels' => ['email'], 'groups' => $hearing],
            'hearing_scheduled' => ['label' => __('Hearing scheduled'), 'group' => $diary, 'description' => __('A new hearing date is fixed.'), 'channels' => ['whatsapp', 'push', 'in_app'], 'groups' => $hearing, 'whatsapp_order' => ['recipient.name', 'case.title', 'hearing.date']],
            'hearing_rescheduled' => ['label' => __('Hearing rescheduled'), 'group' => $diary, 'description' => __('A hearing moves to a new date.'), 'channels' => ['whatsapp', 'push', 'in_app'], 'groups' => $hearing, 'whatsapp_order' => ['recipient.name', 'case.title', 'hearing.date']],
            'hearing_cancelled' => ['label' => __('Hearing cancelled'), 'group' => $diary, 'description' => __('A hearing is cancelled.'), 'channels' => ['whatsapp', 'push', 'in_app'], 'groups' => $hearing, 'whatsapp_order' => ['recipient.name', 'case.title', 'hearing.date']],

            'message' => ['label' => __('New message'), 'group' => __('Messages'), 'description' => __('A chat message arrives.'), 'channels' => $app, 'groups' => ['recipient', 'platform', 'message']],

            'payment' => ['label' => __('Payment received'), 'group' => __('Billing'), 'description' => __('A client payment is recorded.'), 'channels' => $app, 'groups' => ['recipient', 'platform', 'payment', 'client', 'law_firm']],
            'payment_received' => ['label' => __('Payment received (WhatsApp)'), 'group' => __('Billing'), 'description' => __('WhatsApp receipt to the client.'), 'channels' => ['whatsapp'], 'groups' => ['recipient', 'platform', 'payment', 'client', 'law_firm'], 'whatsapp_order' => ['recipient.name', 'payment.amount', 'payment.receipt_number']],
            'plan_payment_received' => ['label' => __('Plan payment received'), 'group' => __('Billing'), 'description' => __('A subscription payment arrives.'), 'channels' => $account, 'groups' => ['recipient', 'platform', 'plan']],
            'plan_activated' => ['label' => __('Plan activated'), 'group' => __('Billing'), 'description' => __('A subscription starts.'), 'channels' => $account, 'groups' => ['recipient', 'platform', 'plan']],
            'plan_changed' => ['label' => __('Plan changed'), 'group' => __('Billing'), 'description' => __('The subscription moves to another plan.'), 'channels' => $account, 'groups' => ['recipient', 'platform', 'plan']],
            'plan_payment_rejected' => ['label' => __('Plan payment not confirmed'), 'group' => __('Billing'), 'description' => __('A subscription payment could not be confirmed.'), 'channels' => $account, 'groups' => ['recipient', 'platform', 'plan']],
            'trial_ending' => ['label' => __('Free trial ending'), 'group' => __('Billing'), 'description' => __('A few days before the trial ends.'), 'channels' => $account, 'groups' => ['recipient', 'platform', 'plan']],
            'plan_expired' => ['label' => __('Plan expired'), 'group' => __('Billing'), 'description' => __('The subscription has ended.'), 'channels' => $account, 'groups' => ['recipient', 'platform', 'plan']],

            'welcome' => ['label' => __('Welcome after sign up'), 'group' => __('Account'), 'description' => __('Right after registration.'), 'channels' => $account, 'groups' => ['recipient', 'platform']],
            'portal_invitation' => ['label' => __('Client portal invitation'), 'group' => __('Account'), 'description' => __('A lawyer invites a client to the portal.'), 'channels' => $account, 'groups' => ['recipient', 'platform', 'invitation']],
            'team_invitation' => ['label' => __('Law firm team invitation'), 'group' => __('Account'), 'description' => __('A firm invites a member.'), 'channels' => $account, 'groups' => ['recipient', 'platform', 'invitation']],
            'verification_approved' => ['label' => __('Lawyer profile verified'), 'group' => __('Account'), 'description' => __('The verification team approves a lawyer profile.'), 'channels' => $account, 'groups' => ['recipient', 'platform', 'profile']],
            'case_update' => ['label' => __('Verification needs attention'), 'group' => __('Account'), 'description' => __('The verification team asks for changes or rejects a profile.'), 'channels' => $account, 'groups' => ['recipient', 'platform']],
            'email_verification_code' => ['label' => __('Email verification code'), 'group' => __('Account'), 'description' => __('Code to confirm an email address.'), 'channels' => ['email'], 'groups' => ['recipient', 'platform', 'code']],
            'password_reset_code' => ['label' => __('Password reset code'), 'group' => __('Account'), 'description' => __('Code to reset a forgotten password.'), 'channels' => ['email'], 'groups' => ['recipient', 'platform', 'code']],

            'feedback_received' => ['label' => __('Feedback received'), 'group' => __('Support'), 'description' => __('Receipt to someone who sends feedback.'), 'channels' => ['email', 'whatsapp'], 'groups' => ['recipient', 'platform', 'support'], 'whatsapp_order' => ['recipient.name', 'platform.name', 'support.reference']],
            'contact_received' => ['label' => __('Contact message received'), 'group' => __('Support'), 'description' => __('Receipt to someone who uses the contact form.'), 'channels' => ['email', 'whatsapp'], 'groups' => ['recipient', 'platform', 'support'], 'whatsapp_order' => ['recipient.name', 'platform.name', 'support.reference']],

            'article_published' => ['label' => __('Article approved'), 'group' => __('Articles and reviews'), 'description' => __('An article is published.'), 'channels' => $app, 'groups' => ['recipient', 'platform', 'article']],
            'article_rejected' => ['label' => __('Article sent back'), 'group' => __('Articles and reviews'), 'description' => __('An article needs changes.'), 'channels' => $app, 'groups' => ['recipient', 'platform', 'article']],
            'review' => ['label' => __('New review on your profile'), 'group' => __('Articles and reviews'), 'description' => __('A review is published on a lawyer profile.'), 'channels' => $app, 'groups' => ['recipient', 'platform', 'review']],
        ];
    }

    /** @return array<string, array<string, mixed>> Events that send on a channel. */
    public static function forChannel(string $channel): array
    {
        return array_filter(self::all(), fn (array $event) => in_array($channel, $event['channels'], true));
    }

    /** @return array<string, mixed>|null */
    public static function find(string $key): ?array
    {
        return self::all()[$key] ?? null;
    }

    /**
     * Old ":placeholder" names of an event's email templates → named placeholders (used to convert saved
     * templates; the old names keep working when a template still contains them).
     *
     * @return array<string, string>
     */
    public static function legacyEmailMap(string $key): array
    {
        $event = self::find($key);
        $groups = $event['groups'] ?? ['recipient', 'platform'];
        $map = [':name' => '{{recipient.name}}', ':site' => '{{platform.name}}'];

        if (in_array('appointment', $groups, true)) {
            $map += [':lawyer' => '{{lawyer.name}}', ':client' => '{{client.name}}', ':date' => '{{appointment.date_time}}', ':status' => '{{appointment.status}}', ':where' => '{{appointment.where}}'];
        }

        if (in_array('hearing', $groups, true)) {
            $map += [':case' => '{{case.title}}', ':court' => '{{hearing.court}}', ':date' => '{{hearing.date}}', ':time' => '{{hearing.time}}'];
        }

        foreach (NotificationPlaceholders::groups() as $group => $spec) {
            if (! in_array($group, $groups, true)) {
                continue;
            }
            foreach ($spec['fields'] as $name => $field) {
                if (isset($field['legacy'])) {
                    $map[':'.$field['legacy']] ??= '{{'.$group.'.'.$name.'}}';
                }
            }
        }

        return $map;
    }
}
