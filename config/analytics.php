<?php

/*
| Admin analytics (docs/Modules/Analytics.md).
| Page views are recorded by App\Http\Middleware\RecordPageVisit on public pages only.
*/

return [

    /* Record public page views. Off = the Traffic tab shows "not recording". */
    'track_visits' => env('ANALYTICS_TRACK_VISITS', true),

    /* Page view rows older than this are deleted by `php artisan model:prune` (daily). */
    'retention_days' => (int) env('ANALYTICS_RETENTION_DAYS', 800),

    /* Dashboard numbers are cached for this many seconds per date range (Today: 60 s). */
    'cache_seconds' => (int) env('ANALYTICS_CACHE_SECONDS', 600),

    /*
    | Referrer hosts → traffic source. Matched against the end of the host, so
    | "m.facebook.com" matches "facebook.com". utm_source wins over the referrer.
    */
    'sources' => [
        'facebook' => ['facebook.com', 'fb.com', 'fb.me', 'messenger.com'],
        'instagram' => ['instagram.com'],
        'linkedin' => ['linkedin.com', 'lnkd.in'],
        'youtube' => ['youtube.com', 'youtu.be'],
        'x' => ['x.com', 'twitter.com', 't.co'],
        'whatsapp' => ['whatsapp.com', 'wa.me'],
        'search' => ['google.', 'bing.com', 'duckduckgo.com', 'yahoo.', 'yandex.', 'baidu.com', 'ecosia.org'],
    ],

    /*
    | Social network insights (followers, reach, post engagement) need each network's API.
    | None is connected yet: set a driver class implementing
    | App\Services\Analytics\Social\SocialInsightsProvider to switch one on.
    */
    'social' => [
        'facebook' => ['driver' => env('ANALYTICS_FACEBOOK_DRIVER')],
        'instagram' => ['driver' => env('ANALYTICS_INSTAGRAM_DRIVER')],
        'linkedin' => ['driver' => env('ANALYTICS_LINKEDIN_DRIVER')],
        'youtube' => ['driver' => env('ANALYTICS_YOUTUBE_DRIVER')],
        'x' => ['driver' => env('ANALYTICS_X_DRIVER')],
    ],

    /* User agents that are never counted (lowercase fragments). */
    'bots' => ['bot', 'crawl', 'spider', 'slurp', 'facebookexternalhit', 'preview', 'headless', 'lighthouse', 'pingdom', 'curl', 'wget', 'python-requests', 'httpclient', 'monitor'],

    /*
    |--------------------------------------------------------------------------
    | Google Analytics 4 (docs/Features/Google-Analytics.md)
    |--------------------------------------------------------------------------
    | Switched on and configured in Admin, Settings, Google Analytics (the measurement IDs and the
    | Measurement Protocol API secret live in the settings table, never here).
    |
    | `events` maps a route name to the GA4 event sent after a SUCCESSFUL submit of that route
    | (redirect without validation errors, or a 2xx JSON answer). The same map serves the website
    | (sent by gtag.js in the browser) and the mobile app (sent from the server through the
    | Measurement Protocol): mobile routes named `api.v1.web.<web name>` reuse the web entry.
    | `params` values: a literal, `route:<parameter>` (a route parameter's key/slug) or
    | `input:<field>` (a request field). Never map anything that identifies a person.
    | A successful submit of an unmapped route sends `action_complete` with `action_name` = route name,
    | except the routes in `ignore`.
    */
    'google' => [
        'events' => [
            // Leads and conversions (mark these as key events in GA).
            'contact.submit' => ['event' => 'generate_lead', 'params' => ['lead_source' => 'contact_form']],
            'portal.book.store' => ['event' => 'generate_lead', 'params' => ['lead_source' => 'appointment_booking']],
            'api.v1.client.book' => ['event' => 'generate_lead', 'params' => ['lead_source' => 'appointment_booking']],
            'billing.checkout' => ['event' => 'begin_checkout'],
            'billing.manual' => ['event' => 'plan_payment_submit'],
            'settings.plan' => ['event' => 'plan_change'],
            'onboarding.organization.store' => ['event' => 'onboarding_complete'],
            'lawyer.verification.submit' => ['event' => 'verification_submit'],
            'verification.code' => ['event' => 'email_verified'],
            'api.v1.auth.email.verify' => ['event' => 'email_verified'],
            'invitations.accept' => ['event' => 'invitation_accept', 'params' => ['invitation_type' => 'team']],
            'portal.invitation.accept' => ['event' => 'invitation_accept', 'params' => ['invitation_type' => 'client_portal']],

            // Practice work.
            'cases.store' => ['event' => 'case_create'],
            'cases.archive' => ['event' => 'case_archive'],
            'cases.hearings.store' => ['event' => 'hearing_schedule'],
            'hearings.reschedule' => ['event' => 'hearing_reschedule'],
            'hearings.outcome' => ['event' => 'hearing_outcome'],
            'hearings.cancel' => ['event' => 'hearing_cancel'],
            'diary.entries.store' => ['event' => 'diary_entry_create'],
            'clients.store' => ['event' => 'client_create'],
            'clients.quick-store' => ['event' => 'client_create', 'params' => ['form' => 'quick']],
            'clients.portal-invite' => ['event' => 'client_portal_invite'],
            'tasks.store' => ['event' => 'task_create'],
            'cases.expenses.store' => ['event' => 'expense_create'],
            'cases.time.store' => ['event' => 'time_entry_create'],
            'cases.time.start' => ['event' => 'timer_start'],
            'documents.store' => ['event' => 'document_upload', 'params' => ['area' => 'workspace']],
            'portal.documents.store' => ['event' => 'document_upload', 'params' => ['area' => 'portal']],
            'documents.shares.store' => ['event' => 'share', 'params' => ['content_type' => 'document']],
            'drafts.store' => ['event' => 'draft_create'],
            'legal-forms.store' => ['event' => 'legal_form_create'],
            'invoices.store' => ['event' => 'invoice_create'],
            'invoices.issue' => ['event' => 'invoice_issue'],
            'invoices.payments.store' => ['event' => 'payment_record'],
            'appointments.store' => ['event' => 'appointment_create'],
            'api.v1.workspace.appointments.store' => ['event' => 'appointment_create'],
            'appointments.transition' => ['event' => 'appointment_status_change', 'params' => ['status' => 'input:status']],
            'api.v1.workspace.appointments.transition' => ['event' => 'appointment_status_change', 'params' => ['status' => 'input:status']],
            'appointments.reschedule' => ['event' => 'appointment_reschedule'],
            'portal.appointments.reschedule' => ['event' => 'appointment_reschedule', 'params' => ['area' => 'portal']],
            'api.v1.client.appointments.reschedule' => ['event' => 'appointment_reschedule', 'params' => ['area' => 'portal']],
            'portal.appointments.cancel' => ['event' => 'appointment_cancel', 'params' => ['area' => 'portal']],
            'api.v1.client.appointments.cancel' => ['event' => 'appointment_cancel', 'params' => ['area' => 'portal']],
            'calendar.store' => ['event' => 'calendar_event_create'],
            'team.invite' => ['event' => 'team_invite'],
            'ai.run' => ['event' => 'ai_assistant_use', 'params' => ['ai_feature' => 'input:feature']],
            'legal-tools.calculate' => ['event' => 'legal_tool_calculate', 'params' => ['tool' => 'route:tool']],
            'legal-tools.calculations.store' => ['event' => 'legal_tool_save'],
            'legal-tools.pdf' => ['event' => 'file_download', 'params' => ['file_type' => 'legal_tool_pdf', 'tool' => 'route:tool']],

            // Messages, content, community.
            'messages.store' => ['event' => 'message_send'],
            'messages.direct' => ['event' => 'message_send'],
            'messages.send' => ['event' => 'message_send'],
            'portal.messages.store' => ['event' => 'message_send', 'params' => ['area' => 'portal']],
            'portal.messages.send' => ['event' => 'message_send', 'params' => ['area' => 'portal']],
            'lawyers.favourite' => ['event' => 'lawyer_favourite'],
            'api.v1.lawyers.favourite' => ['event' => 'lawyer_favourite'],
            'portal.reviews.store' => ['event' => 'review_submit'],
            'lawyer.reviews.respond' => ['event' => 'review_respond'],
            'lawyer.articles.store' => ['event' => 'article_create'],
            'articles.comments.store' => ['event' => 'article_comment'],
            'articles.like' => ['event' => 'article_like'],
            'feedback.store' => ['event' => 'feedback_submit'],

            // Account.
            'locale.update' => ['event' => 'language_change', 'params' => ['language' => 'input:locale']],
            'theme.update' => ['event' => 'theme_change', 'params' => ['theme' => 'input:theme']],
            'account.deletion.request' => ['event' => 'account_deletion_request'],
            'account.whatsapp-consent.store' => ['event' => 'whatsapp_opt_in'],
            'two-factor.confirm' => ['event' => 'two_factor_enable'],
            'api.v1.two-factor.confirm' => ['event' => 'two_factor_enable'],
            'api.v1.auth.password.update' => ['event' => 'password_reset'],
            'password.update' => ['event' => 'password_reset'],
        ],

        /* Successful submits of these routes send nothing (sign-in/up come from the Login and Registered events). */
        'ignore' => [
            'login.store', 'register.store', 'logout', 'two-factor.login.store', 'password.confirm.store', 'password.email',
            'password.code.verify', 'verification.send', 'two-factor.enable', 'two-factor.regenerate-recovery-codes',
            'api.v1.auth.login', 'api.v1.auth.google', 'api.v1.auth.two-factor', 'api.v1.auth.register', 'api.v1.auth.logout',
            'api.v1.auth.password.email', 'api.v1.auth.password.code', 'api.v1.auth.email.resend', 'api.v1.analytics.events',
            'account.device-token.store', 'account.device-token.destroy', 'api.v1.device-token.store', 'api.v1.device-token.destroy',
            'notifications.read-all', 'api.v1.notifications.read-all', 'api.v1.notifications.read', 'messages.read', 'messages.read-all',
            'portal.messages.read', 'portal.messages.read-all', 'inbox.read', 'organizations.switch', 'time.stop',
            'webhooks.*', 'boost.*', 'api.judgments.*', 'api.app.*',
        ],

        /* Measurement Protocol endpoint (the debug one validates without recording). */
        'endpoint' => 'https://www.google-analytics.com/mp/collect',
        'debug_endpoint' => 'https://www.google-analytics.com/debug/mp/collect',
    ],
];
