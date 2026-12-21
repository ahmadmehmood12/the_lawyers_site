<?php

use App\Http\Controllers\Account\GoogleCalendarController;
use App\Http\Controllers\Admin\AnalyticsController;
use App\Http\Controllers\Admin\AppointmentOverviewController;
use App\Http\Controllers\Admin\BackgroundWorkController;
use App\Http\Controllers\Admin\BrandColorController;
use App\Http\Controllers\Admin\ContentController;
use App\Http\Controllers\Admin\CourtCalendarController;
use App\Http\Controllers\Admin\DashboardController;
use App\Http\Controllers\Admin\FaqController;
use App\Http\Controllers\Admin\GoogleAnalyticsController;
use App\Http\Controllers\Admin\JudgeTransferController;
use App\Http\Controllers\Admin\LegalFormTemplateController;
use App\Http\Controllers\Admin\LegalTools\LegalContentController;
use App\Http\Controllers\Admin\NotificationTemplateController;
use App\Http\Controllers\Admin\OrganizationController;
use App\Http\Controllers\Admin\PaymentController;
use App\Http\Controllers\Admin\PlatformController;
use App\Http\Controllers\Admin\ReferenceDataController;
use App\Http\Controllers\Admin\ReportedJudgmentController;
use App\Http\Controllers\Admin\RoleController;
use App\Http\Controllers\Admin\ShowcaseController;
use App\Http\Controllers\Admin\SupportInboxController;
use App\Http\Controllers\Admin\TypographyController;
use App\Http\Controllers\Admin\UserController;
use App\Http\Controllers\Admin\VerificationController;
use Illuminate\Support\Facades\Route;

/*
| Admin panel — platform staff only. Each group requires a specific Spatie
| permission (super-admin passes via Gate::before). View ≠ manage.
*/
Route::middleware(['auth', 'verified', 'account:platform'])->prefix('admin')->name('admin.')->group(function () {
    Route::get('/', DashboardController::class)->name('dashboard');
    Route::get('analytics', AnalyticsController::class)->middleware('permission:analytics.platform')->name('analytics.index');

    Route::middleware('permission:users.view')->group(function () {
        Route::get('users', [UserController::class, 'index'])->name('users.index');
        Route::put('users/{user}/status', [UserController::class, 'updateStatus'])->name('users.status');
        Route::put('users/{user}/roles', [UserController::class, 'updateRoles'])->name('users.roles');
        Route::post('users/staff', [UserController::class, 'storeStaff'])->name('users.staff.store');
    });

    Route::middleware('permission:verification.review')->group(function () {
        Route::get('verifications', [VerificationController::class, 'index'])->name('verifications.index');
        Route::get('verifications/{verification}', [VerificationController::class, 'show'])->name('verifications.show');
        Route::post('verifications/{verification}/transition', [VerificationController::class, 'transition'])->name('verifications.transition');
        Route::get('verification-documents/{document}', [VerificationController::class, 'document'])->name('verifications.document');
    });

    Route::middleware('permission:organizations.view')->group(function () {
        Route::get('organizations', [OrganizationController::class, 'index'])->name('organizations.index');
        Route::put('organizations/{organization}/plan', [OrganizationController::class, 'updatePlan'])->name('organizations.plan');
        Route::put('organizations/{organization}/status', [OrganizationController::class, 'updateStatus'])->name('organizations.status');
    });

    Route::middleware('permission:reference.manage')->group(function () {
        Route::get('courts', [ReferenceDataController::class, 'index'])->defaults('resource', 'courts')->name('courts.index');
        Route::get('judges', [ReferenceDataController::class, 'index'])->defaults('resource', 'judges')->name('judges.index');
        Route::get('specializations', [ReferenceDataController::class, 'index'])->defaults('resource', 'specializations')->name('specializations.index');
        Route::get('geography', [ReferenceDataController::class, 'index'])->defaults('resource', 'provinces')->name('geography.index');
        Route::post('judges/swap', [JudgeTransferController::class, 'swap'])->name('judges.swap');
        Route::post('judges/{judge}/transfer', [JudgeTransferController::class, 'transfer'])->name('judges.transfer');
        Route::get('reference/{resource}', [ReferenceDataController::class, 'index'])->name('reference.index');
        Route::post('reference/{resource}', [ReferenceDataController::class, 'store'])->name('reference.store');
        Route::put('reference/{resource}/{id}', [ReferenceDataController::class, 'update'])->whereNumber('id')->name('reference.update');
        Route::delete('reference/{resource}/{id}', [ReferenceDataController::class, 'destroy'])->whereNumber('id')->name('reference.destroy');
    });

    Route::middleware('permission:templates.manage')->group(function () {
        Route::get('templates', [ContentController::class, 'templates'])->name('templates.index');
        Route::post('templates', [ContentController::class, 'saveTemplate'])->name('templates.store');
        Route::put('templates/{template}', [ContentController::class, 'saveTemplate'])->name('templates.update');
        Route::get('legal-forms', [LegalFormTemplateController::class, 'index'])->name('legal-forms.index');
        Route::post('legal-forms', [LegalFormTemplateController::class, 'store'])->name('legal-forms.store');
        Route::put('legal-forms/{form}', [LegalFormTemplateController::class, 'update'])->name('legal-forms.update');
        Route::delete('legal-forms/{form}', [LegalFormTemplateController::class, 'destroy'])->name('legal-forms.destroy');
    });

    Route::middleware('permission:content.moderate')->group(function () {
        Route::get('moderation', [ContentController::class, 'moderation'])->name('articles.index');
        Route::get('moderation/reviews', [ContentController::class, 'moderation'])->defaults('tab', 'reviews')->name('reviews.index');
        // Decisions accept PUT or POST; a stray GET (reload, back button) returns to the list instead of a 405.
        Route::match(['put', 'post'], 'moderation/articles/{article:id}', [ContentController::class, 'moderateArticle'])->name('articles.moderate');
        Route::match(['put', 'post'], 'moderation/reviews/{review}', [ContentController::class, 'moderateReview'])->name('reviews.moderate');
        Route::match(['put', 'post'], 'moderation/comments/{comment}', [ContentController::class, 'moderateComment'])->name('comments.moderate');
        Route::get('moderation/{kind}/{id}', fn (string $kind) => redirect()->route('admin.articles.index', ['tab' => in_array($kind, ['articles', 'reviews', 'comments'], true) ? $kind : 'articles']))
            ->whereIn('kind', ['articles', 'reviews', 'comments'])->whereNumber('id');
        Route::get('pages', [ContentController::class, 'pages'])->name('pages.index');
        Route::post('pages', [ContentController::class, 'storePage'])->name('pages.store');
        Route::put('pages/{page}', [ContentController::class, 'savePage'])->name('pages.update');
        Route::delete('pages/{page}', [ContentController::class, 'destroyPage'])->name('pages.destroy');
    });

    // Homepage showcase: testimonials (text and video), team and designations (docs/Modules/Showcase.md).
    Route::middleware('permission:content.moderate')->group(function () {
        Route::get('testimonials', [ShowcaseController::class, 'testimonials'])->name('testimonials.index');
        Route::get('video-reviews', [ShowcaseController::class, 'videoReviews'])->name('video-reviews.index');
        Route::post('testimonials', [ShowcaseController::class, 'storeTestimonial'])->name('testimonials.store');
        Route::post('testimonials/{testimonial}', [ShowcaseController::class, 'updateTestimonial'])->name('testimonials.update');
        Route::put('testimonials/{testimonial}/toggle', [ShowcaseController::class, 'toggleTestimonial'])->name('testimonials.toggle');
        Route::delete('testimonials/{testimonial}', [ShowcaseController::class, 'destroyTestimonial'])->name('testimonials.destroy');
        Route::get('team', [ShowcaseController::class, 'team'])->name('team.index');
        Route::post('team', [ShowcaseController::class, 'storeMember'])->name('team.store');
        Route::post('team/{member}', [ShowcaseController::class, 'updateMember'])->name('team.update');
        Route::delete('team/{member}', [ShowcaseController::class, 'destroyMember'])->name('team.destroy');
        Route::post('team-designations', [ShowcaseController::class, 'storeDesignation'])->name('team-designations.store');
        Route::put('team-designations/{designation}', [ShowcaseController::class, 'updateDesignation'])->name('team-designations.update');
        Route::delete('team-designations/{designation}', [ShowcaseController::class, 'destroyDesignation'])->name('team-designations.destroy');
        Route::get('judgments', [ReportedJudgmentController::class, 'index'])->name('judgments.index');
        Route::post('judgments', [ReportedJudgmentController::class, 'store'])->name('judgments.store');
        Route::post('judgments/import', [ReportedJudgmentController::class, 'import'])->name('judgments.import');
        Route::post('judgments/{judgment}', [ReportedJudgmentController::class, 'update'])->name('judgments.update');
        Route::delete('judgments/{judgment}', [ReportedJudgmentController::class, 'destroy'])->name('judgments.destroy');
        Route::get('court-calendar', [CourtCalendarController::class, 'index'])->name('court-calendar.index');
        Route::post('court-calendar', [CourtCalendarController::class, 'store'])->name('court-calendar.store');
        Route::put('court-calendar/{holiday}', [CourtCalendarController::class, 'update'])->name('court-calendar.update');
        Route::delete('court-calendar/{holiday}', [CourtCalendarController::class, 'destroy'])->name('court-calendar.destroy');
        Route::get('faqs', [FaqController::class, 'index'])->name('faqs.index');
        Route::post('faqs', [FaqController::class, 'store'])->name('faqs.store');
        Route::put('faqs/{faq}', [FaqController::class, 'update'])->name('faqs.update');
        Route::put('faqs/{faq}/toggle', [FaqController::class, 'toggle'])->name('faqs.toggle');
        Route::delete('faqs/{faq}', [FaqController::class, 'destroy'])->name('faqs.destroy');
    });

    // Legal Tools content and calculator rules (docs/Modules/Legal-Tools.md#admin). Publishing needs legal_content.publish (checked in ContentWorkflow).
    Route::middleware('permission:legal_content.manage')->prefix('legal-tools')->name('legal-tools.')->group(function () {
        Route::get('/', [LegalContentController::class, 'overview'])->name('overview');
        Route::get('{type}', [LegalContentController::class, 'index'])->whereIn('type', array_keys(LegalContentController::TYPES))->name('index');
        Route::post('{type}', [LegalContentController::class, 'store'])->whereIn('type', array_keys(LegalContentController::TYPES))->name('store');
        Route::post('{type}/bulk', [LegalContentController::class, 'bulk'])->whereIn('type', array_keys(LegalContentController::TYPES))->name('bulk');
        Route::put('{type}/{id}', [LegalContentController::class, 'update'])->whereIn('type', array_keys(LegalContentController::TYPES))->whereNumber('id')->name('update');
        Route::post('{type}/{id}/status', [LegalContentController::class, 'status'])->whereIn('type', array_keys(LegalContentController::TYPES))->whereNumber('id')->name('status');
        Route::get('{type}/{id}/history', [LegalContentController::class, 'history'])->whereIn('type', array_keys(LegalContentController::TYPES))->whereNumber('id')->name('history');
        Route::delete('{type}/{id}', [LegalContentController::class, 'destroy'])->whereIn('type', array_keys(LegalContentController::TYPES))->whereNumber('id')->name('destroy');
    });

    Route::middleware('permission:support.manage')->group(function () {
        Route::get('complaints', [ContentController::class, 'complaints'])->name('complaints.index');
        Route::put('complaints/{complaint}', [ContentController::class, 'updateComplaint'])->name('complaints.update');
        Route::get('feedback', [SupportInboxController::class, 'index'])->name('feedback.index');
        Route::put('feedback/{message}', [SupportInboxController::class, 'update'])->name('feedback.update');
    });

    Route::middleware('permission:roles.manage')->group(function () {
        Route::get('roles', [RoleController::class, 'index'])->name('roles.index');
        Route::post('roles', [RoleController::class, 'store'])->name('roles.store');
        Route::put('roles/{role}', [RoleController::class, 'update'])->name('roles.update');
        Route::delete('roles/{role}', [RoleController::class, 'destroy'])->name('roles.destroy');
    });

    Route::middleware('permission:billing.manage')->group(function () {
        Route::get('plans', [PlatformController::class, 'plans'])->name('plans.index');
        Route::post('plans', [PlatformController::class, 'savePlan'])->name('plans.store');
        Route::put('plans/{plan}', [PlatformController::class, 'savePlan'])->name('plans.update');

        Route::get('payment-methods', [PaymentController::class, 'methods'])->name('payment-methods.index');
        Route::post('payment-methods', [PaymentController::class, 'storeMethod'])->name('payment-methods.store');
        Route::put('payment-methods/{paymentMethod}', [PaymentController::class, 'updateMethod'])->name('payment-methods.update');
        Route::get('plan-payments', [PaymentController::class, 'index'])->name('payments.index');
        Route::post('plan-payments/{planPayment}/approve', [PaymentController::class, 'approve'])->name('payments.approve');
        Route::post('plan-payments/{planPayment}/reject', [PaymentController::class, 'reject'])->name('payments.reject');
        Route::get('plan-payments/{planPayment}/screenshot', [PaymentController::class, 'screenshot'])->name('payments.screenshot');
    });

    Route::middleware('permission:settings.manage')->group(function () {
        // Notifications (docs/Features/Notification-Templates.md): templates per channel, delivery log, tests.
        Route::get('notifications', [NotificationTemplateController::class, 'index'])->name('notifications.index');
        Route::get('email-templates', fn () => redirect()->route('admin.notifications.index', ['tab' => 'email']))->name('email-templates.index');
        Route::prefix('notifications/templates/{channel}')->whereIn('channel', ['email', 'whatsapp', 'push', 'in_app'])->name('notification-templates.')->group(function () {
            Route::get('create', [NotificationTemplateController::class, 'create'])->name('create');
            Route::post('/', [NotificationTemplateController::class, 'store'])->name('store');
            Route::post('preview', [NotificationTemplateController::class, 'preview'])->middleware('throttle:120,1')->name('preview');
            Route::post('test', [NotificationTemplateController::class, 'test'])->middleware('throttle:6,1')->name('test');
            Route::get('{template}/edit', [NotificationTemplateController::class, 'edit'])->whereNumber('template')->name('edit');
            Route::put('{template}', [NotificationTemplateController::class, 'update'])->whereNumber('template')->name('update');
            Route::post('{template}/duplicate', [NotificationTemplateController::class, 'duplicate'])->whereNumber('template')->name('duplicate');
            Route::patch('{template}/status', [NotificationTemplateController::class, 'status'])->whereNumber('template')->name('status');
            Route::delete('{template}', [NotificationTemplateController::class, 'destroy'])->whereNumber('template')->name('destroy');
        });
        Route::get('settings', [PlatformController::class, 'settings'])->name('settings.edit');

        // Scheduler & Queue: scheduled-task runs, queued jobs, workers and failed jobs (real recorded data).
        Route::get('scheduler', [BackgroundWorkController::class, 'index'])->name('background-work.index');
        Route::post('scheduler/failed-jobs/retry-all', [BackgroundWorkController::class, 'retryAll'])->middleware('throttle:6,1')->name('background-work.retry-all');
        Route::post('scheduler/failed-jobs/{uuid}/retry', [BackgroundWorkController::class, 'retry'])->middleware('throttle:30,1')->name('background-work.retry');
        Route::delete('scheduler/failed-jobs/{uuid}', [BackgroundWorkController::class, 'forget'])->middleware('throttle:30,1')->name('background-work.forget');
        Route::put('settings', [PlatformController::class, 'saveSettings'])->name('settings.update');
        Route::put('settings/whatsapp', [PlatformController::class, 'saveWhatsAppSettings'])->name('whatsapp-settings.update');
        Route::post('settings/whatsapp/test', [PlatformController::class, 'testWhatsApp'])->middleware('throttle:10,1')->name('whatsapp-settings.test');
        Route::post('settings/whatsapp/test-message', [PlatformController::class, 'sendWhatsAppTest'])->middleware('throttle:6,1')->name('whatsapp-settings.test-message');
        Route::post('notifications/test', [PlatformController::class, 'sendNotificationTest'])->middleware('throttle:6,1')->name('notifications.test');
        Route::put('settings/mail', [PlatformController::class, 'saveMailSettings'])->name('mail-settings.update');
        Route::post('settings/mail/test', [PlatformController::class, 'sendTestMail'])->middleware('throttle:6,1')->name('mail-settings.test');
        Route::post('settings/branding', [PlatformController::class, 'saveBrandingSettings'])->name('branding-settings.update');
        Route::put('settings/brand-colors', [BrandColorController::class, 'update'])->name('brand-colors.update');
        Route::get('settings/brand-colors/preview', [BrandColorController::class, 'preview'])->middleware('throttle:120,1')->name('brand-colors.preview');
        Route::get('settings/brand-colors/email-preview', [BrandColorController::class, 'emailPreview'])->middleware('throttle:120,1')->name('brand-colors.email-preview');
        Route::post('settings/auth-media', [PlatformController::class, 'saveAuthMediaSettings'])->name('auth-media-settings.update');
        Route::put('settings/google', [PlatformController::class, 'saveGoogleSettings'])->name('google-settings.update');
        Route::put('settings/google-calendar', [PlatformController::class, 'saveGoogleCalendarSettings'])->name('google-calendar-settings.update');
        Route::get('settings/google-calendar/connect', [GoogleCalendarController::class, 'connectPlatform'])->middleware('throttle:10,1')->name('google-calendar.connect');
        Route::delete('settings/google-calendar/platform', [GoogleCalendarController::class, 'disconnectPlatform'])->name('google-calendar.disconnect');
        Route::post('settings/mobile-app', [PlatformController::class, 'saveMobileAppSettings'])->name('mobile-app-settings.update');
        Route::put('settings/google-analytics', [GoogleAnalyticsController::class, 'update'])->name('google-analytics-settings.update');
        Route::post('settings/google-analytics/test', [GoogleAnalyticsController::class, 'test'])->middleware('throttle:6,1')->name('google-analytics-settings.test');
        Route::put('settings/fonts', [TypographyController::class, 'update'])->name('font-settings.update');
        Route::post('settings/fonts/library', [TypographyController::class, 'store'])->middleware('throttle:20,1')->name('fonts.store');
        Route::delete('settings/fonts/library/{font}', [TypographyController::class, 'destroy'])->name('fonts.destroy');
    });

    Route::get('appointments', [AppointmentOverviewController::class, 'index'])->middleware('permission:organizations.view')->name('appointments.index');
    Route::get('audit', [PlatformController::class, 'audit'])->middleware('permission:audit.view')->name('audit.index');
});
