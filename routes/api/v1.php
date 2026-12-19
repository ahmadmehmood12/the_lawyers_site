<?php

use App\Http\Controllers\Account\DeviceTokenController;
use App\Http\Controllers\Account\GoogleCalendarController;
use App\Http\Controllers\Api\V1\AccountController;
use App\Http\Controllers\Api\V1\AnalyticsEventController;
use App\Http\Controllers\Api\V1\AuthController;
use App\Http\Controllers\Api\V1\ClientPortalController;
use App\Http\Controllers\Api\V1\DirectoryController;
use App\Http\Controllers\Api\V1\WorkspaceController;
use App\Http\Controllers\Portal\PortalController;
use App\Http\Controllers\Public\ArticleController;
use App\Http\Controllers\Public\ReportedJudgmentController;
use App\Http\Controllers\Shared\ConversationController;
use App\Http\Controllers\Workspace\AiController;
use App\Http\Controllers\Workspace\AnalyticsController;
use App\Http\Controllers\Workspace\CaseController;
use App\Http\Controllers\Workspace\ClientController;
use App\Http\Controllers\Workspace\DocumentController;
use App\Http\Controllers\Workspace\DraftController;
use App\Http\Controllers\Workspace\HearingController;
use App\Http\Controllers\Workspace\InvoiceController;
use App\Http\Controllers\Workspace\LawyerProfileController;
use App\Http\Controllers\Workspace\LegalTools\LegalLibraryController;
use App\Http\Controllers\Workspace\LegalTools\LegalToolController;
use App\Http\Controllers\Workspace\LegalTools\SavedCalculationController;
use App\Http\Controllers\Workspace\TaskController;
use App\Http\Controllers\Workspace\VerificationController;
use Illuminate\Support\Facades\Route;

/*
| Mobile REST API v1 (prefix /api/v1, names api.v1.*). Sanctum bearer tokens.
| Same middleware stack as the web areas: verified email, account type, organization context.
| Swagger annotations live in app/Swagger; docs at /api/documentation.
*/

// Public: sign-in / sign-up / password reset (same throttles as the web forms).
Route::prefix('auth')->name('auth.')->group(function () {
    Route::post('login', [AuthController::class, 'login'])->middleware('throttle:login')->name('login');
    Route::post('google', [AuthController::class, 'google'])->middleware('throttle:10,1,v1-auth-google')->name('google');
    Route::post('two-factor-challenge', [AuthController::class, 'twoFactorChallenge'])->middleware('throttle:6,1,v1-two-factor')->name('two-factor');
    Route::get('register/options', [AuthController::class, 'registrationOptions'])->name('register.options');
    Route::post('register', [AuthController::class, 'register'])->middleware('throttle:6,1,v1-register')->name('register');
    Route::post('forgot-password', [AuthController::class, 'forgotPassword'])->middleware('throttle:6,1,v1-password-email')->name('password.email');
    Route::post('forgot-password/verify-code', [AuthController::class, 'verifyResetCode'])->middleware('throttle:10,1,v1-password-code')->name('password.code');
    Route::post('reset-password', [AuthController::class, 'resetPassword'])->middleware('throttle:6,1,v1-password-update')->name('password.update');
});

// Google Analytics: the app's screen views and taps (guests too; a bearer token, when sent, adds the user type).
Route::post('analytics/events', [AnalyticsEventController::class, 'store'])->middleware('throttle:60,1,v1-analytics-events')->name('analytics.events');

// Public discovery.
Route::middleware('throttle:120,1,v1-public')->group(function () {
    Route::get('home', [DirectoryController::class, 'home'])->name('home');
    Route::get('specializations', [DirectoryController::class, 'specializations'])->name('specializations');
    Route::get('lawyers/filters', [DirectoryController::class, 'filters'])->name('lawyers.filters');
    Route::get('lawyers', [DirectoryController::class, 'lawyers'])->name('lawyers.index');
    Route::get('lawyers/{lawyer:slug}', [DirectoryController::class, 'lawyer'])->name('lawyers.show');
    Route::get('lawyers/{lawyer:slug}/slots', [DirectoryController::class, 'slots'])->name('lawyers.slots');
    Route::get('firms', [DirectoryController::class, 'firms'])->name('firms.index');
    Route::get('firms/{firm:slug}', [DirectoryController::class, 'firm'])->name('firms.show');
});

// Any signed-in user (verification not required, like the web's allowed routes).
Route::middleware(['auth:sanctum', 'api.active'])->group(function () {
    Route::get('auth/me', [AuthController::class, 'me'])->name('auth.me');
    Route::post('auth/logout', [AuthController::class, 'logout'])->name('auth.logout');
    Route::post('auth/email/verify', [AuthController::class, 'verifyEmail'])->middleware('throttle:10,1,v1-auth-email-verify')->name('auth.email.verify');
    Route::post('auth/email/resend', [AuthController::class, 'resendVerification'])->middleware('throttle:6,1,v1-auth-email-resend')->name('auth.email.resend');

    Route::post('account/device-token', [DeviceTokenController::class, 'store'])->middleware('throttle:30,1,v1-device-token-store')->name('device-token.store');
    Route::delete('account/device-token', [DeviceTokenController::class, 'destroy'])->name('device-token.destroy');
});

Route::middleware(['auth:sanctum', 'api.active', 'verified'])->group(function () {
    Route::put('account/profile', [AccountController::class, 'updateProfile'])->name('account.profile');
    Route::put('account/password', [AccountController::class, 'updatePassword'])->middleware('throttle:6,1,v1-account-password')->name('account.password');
    Route::get('account/two-factor', [AccountController::class, 'twoFactor'])->name('two-factor.show');
    Route::post('account/two-factor', [AccountController::class, 'enableTwoFactor'])->middleware('throttle:6,1,v1-two-factor-enable')->name('two-factor.enable');
    Route::post('account/two-factor/confirm', [AccountController::class, 'confirmTwoFactor'])->middleware('throttle:6,1,v1-two-factor-confirm')->name('two-factor.confirm');
    Route::post('account/two-factor/recovery-codes', [AccountController::class, 'recoveryCodes'])->middleware('throttle:6,1,v1-two-factor-recovery-codes')->name('two-factor.recovery-codes');
    Route::post('account/two-factor/recovery-codes/regenerate', [AccountController::class, 'regenerateRecoveryCodes'])->middleware('throttle:6,1,v1-two-factor-recovery-codes-regenerate')->name('two-factor.recovery-codes.regenerate');
    Route::delete('account/two-factor', [AccountController::class, 'disableTwoFactor'])->middleware('throttle:6,1,v1-two-factor-disable')->name('two-factor.disable');

    Route::get('notifications', [AccountController::class, 'notifications'])->name('notifications.index');
    Route::post('notifications/read-all', [AccountController::class, 'readAllNotifications'])->name('notifications.read-all');
    Route::post('notifications/{id}/read', [AccountController::class, 'readNotification'])->name('notifications.read');
    Route::get('notifications/preferences', [AccountController::class, 'preferences'])->name('notifications.preferences');
    Route::put('notifications/preferences', [AccountController::class, 'updatePreferences'])->name('notifications.preferences.update');

    Route::post('lawyers/{lawyer:slug}/favourite', [DirectoryController::class, 'toggleFavourite'])->name('lawyers.favourite');
});

// Client portal.
Route::middleware(['auth:sanctum', 'api.active', 'verified', 'account:client'])->prefix('client')->name('client.')->group(function () {
    Route::get('dashboard', [ClientPortalController::class, 'dashboard'])->name('dashboard');
    Route::get('cases', [ClientPortalController::class, 'cases'])->name('cases.index');
    Route::get('cases/{case}', [ClientPortalController::class, 'showCase'])->whereNumber('case')->name('cases.show');
    Route::get('documents', [ClientPortalController::class, 'documents'])->name('documents');
    Route::get('invoices', [ClientPortalController::class, 'invoices'])->name('invoices.index');
    Route::get('invoices/{invoice}', [ClientPortalController::class, 'showInvoice'])->whereNumber('invoice')->name('invoices.show');
    Route::get('favourites', [ClientPortalController::class, 'favourites'])->name('favourites');
    Route::get('appointments', [ClientPortalController::class, 'appointments'])->name('appointments.index');
    Route::post('lawyers/{lawyer:slug}/book', [ClientPortalController::class, 'book'])->middleware('throttle:10,1,v1-book')->name('book');
    Route::post('appointments/{appointment}/cancel', [ClientPortalController::class, 'cancel'])->name('appointments.cancel');
    Route::get('appointments/{appointment}/slots', [ClientPortalController::class, 'slots'])->name('appointments.slots');
    Route::post('appointments/{appointment}/reschedule', [ClientPortalController::class, 'reschedule'])->middleware('throttle:10,1,v1-appointments-reschedule')->name('appointments.reschedule');
});

// Lawyer / law firm workspace.
Route::middleware(['auth:sanctum', 'api.active', 'verified', 'account:lawyer,staff', 'workspace'])->prefix('workspace')->name('workspace.')->group(function () {
    Route::get('dashboard', [WorkspaceController::class, 'dashboard'])->name('dashboard');
    Route::get('cases', [WorkspaceController::class, 'cases'])->name('cases.index');
    Route::get('cases/{case}', [WorkspaceController::class, 'showCase'])->whereNumber('case')->name('cases.show');
    Route::get('diary', [WorkspaceController::class, 'diary'])->name('diary');
    Route::get('clients', [WorkspaceController::class, 'clients'])->name('clients.index');
    Route::get('clients/{client}', [WorkspaceController::class, 'showClient'])->whereNumber('client')->name('clients.show');
    Route::get('invoices', [WorkspaceController::class, 'invoices'])->name('invoices.index');
    Route::get('invoices/{invoice}', [WorkspaceController::class, 'showInvoice'])->whereNumber('invoice')->name('invoices.show');
    Route::get('team', [WorkspaceController::class, 'team'])->name('team');
    Route::get('appointments', [WorkspaceController::class, 'appointments'])->name('appointments.index');
    Route::post('appointments', [WorkspaceController::class, 'storeAppointment'])->name('appointments.store');
    Route::get('appointments/{appointment}', [WorkspaceController::class, 'showAppointment'])->whereNumber('appointment')->name('appointments.show');
    Route::post('appointments/{appointment}/status', [WorkspaceController::class, 'transitionAppointment'])->name('appointments.transition');
    Route::post('appointments/{appointment}/reschedule', [WorkspaceController::class, 'rescheduleAppointment'])->name('appointments.reschedule');
    Route::get('availability', [WorkspaceController::class, 'availability'])->name('availability');
    Route::put('availability', [WorkspaceController::class, 'updateAvailability'])->name('availability.update');
});

/*
| Web actions reused as-is (middleware `api.web`, App\Support\ApiBridge): the SAME controller method,
| FormRequest, policy, service and notifications as the web route of the same name, with the web
| route's own middleware and throttles. Page reads return the page props; writes return the flash
| message + where the web would go next ({route, params}); files stream as on the web.
*/
Route::middleware(['auth:sanctum', 'api.active', 'verified', 'account:lawyer,staff', 'workspace', 'api.web'])->prefix('workspace')->name('web.')->group(function () {
    // Google Calendar + Meet: disconnect (connecting needs Google's consent screen in a browser, on the website).
    Route::delete('account/google-calendar', [GoogleCalendarController::class, 'disconnect'])->name('account.google-calendar.destroy');
    // Clients
    Route::get('clients/create', [ClientController::class, 'create'])->name('clients.create');
    Route::post('clients', [ClientController::class, 'store'])->name('clients.store');
    Route::get('clients/{client}/edit', [ClientController::class, 'edit'])->name('clients.edit');
    Route::put('clients/{client}', [ClientController::class, 'update'])->name('clients.update');
    Route::delete('clients/{client}', [ClientController::class, 'destroy'])->name('clients.destroy');
    Route::post('clients/{client}/portal-invite', [ClientController::class, 'invitePortal'])->middleware('throttle:10,1,v1-portal-invite')->name('clients.portal-invite');
    // Cases
    Route::get('cases/create', [CaseController::class, 'create'])->name('cases.create');
    Route::post('cases', [CaseController::class, 'store'])->name('cases.store');
    Route::get('cases/{case}/edit', [CaseController::class, 'edit'])->name('cases.edit');
    Route::put('cases/{case}', [CaseController::class, 'update'])->name('cases.update');
    Route::post('cases/{case}/archive', [CaseController::class, 'archive'])->name('cases.archive');
    // Hearings
    Route::post('cases/{case}/hearings', [HearingController::class, 'store'])->name('cases.hearings.store');
    Route::put('hearings/{hearing}', [HearingController::class, 'update'])->name('hearings.update');
    Route::post('hearings/{hearing}/reschedule', [HearingController::class, 'reschedule'])->name('hearings.reschedule');
    Route::post('hearings/{hearing}/cancel', [HearingController::class, 'cancel'])->name('hearings.cancel');
    Route::post('hearings/{hearing}/outcome', [HearingController::class, 'outcome'])->name('hearings.outcome');
    // Tasks
    Route::get('tasks', [TaskController::class, 'index'])->name('tasks.index');
    Route::post('tasks', [TaskController::class, 'store'])->name('tasks.store');
    Route::put('tasks/{task}', [TaskController::class, 'update'])->name('tasks.update');
    Route::post('tasks/{task}/toggle', [TaskController::class, 'toggle'])->name('tasks.toggle');
    Route::post('tasks/{task}/status', [TaskController::class, 'status'])->name('tasks.status');
    // Documents
    Route::get('documents', [DocumentController::class, 'index'])->name('documents.index');
    Route::post('documents', [DocumentController::class, 'store'])->middleware('throttle:60,1,v1-documents-store')->name('documents.store');
    Route::get('documents/{document}', [DocumentController::class, 'show'])->name('documents.show');
    Route::put('documents/{document}', [DocumentController::class, 'update'])->name('documents.update');
    Route::delete('documents/{document}', [DocumentController::class, 'destroy'])->name('documents.destroy');
    Route::post('documents/{document}/versions', [DocumentController::class, 'addVersion'])->name('documents.versions.store');
    Route::get('documents/{document}/download/{version?}', [DocumentController::class, 'download'])->name('documents.download');
    Route::post('documents/{document}/shares', [DocumentController::class, 'share'])->name('documents.shares.store');
    // Drafting
    Route::get('drafts', [DraftController::class, 'index'])->name('drafts.index');
    Route::get('drafts/create', [DraftController::class, 'create'])->name('drafts.create');
    Route::post('drafts', [DraftController::class, 'store'])->name('drafts.store');
    Route::get('drafts/{draft}', [DraftController::class, 'edit'])->name('drafts.edit');
    Route::put('drafts/{draft}', [DraftController::class, 'update'])->name('drafts.update');
    Route::post('drafts/{draft}/status', [DraftController::class, 'status'])->name('drafts.status');
    Route::get('drafts/{draft}/export/{format}', [DraftController::class, 'export'])->name('drafts.export');
    // Messages
    Route::get('messages', [ConversationController::class, 'index'])->name('messages.index');
    Route::post('messages', [ConversationController::class, 'store'])->name('messages.store');
    Route::get('messages/lawyers', [ConversationController::class, 'searchLawyers'])->middleware('throttle:120,1,v1-messages-lawyers')->name('messages.lawyers');
    Route::post('messages/direct', [ConversationController::class, 'startDirect'])->middleware('throttle:30,1,v1-messages-direct')->name('messages.direct');
    Route::post('messages/read-all', [ConversationController::class, 'markAllRead'])->name('messages.read-all');
    Route::get('messages/{conversation}', [ConversationController::class, 'show'])->name('messages.show');
    Route::post('messages/{conversation}', [ConversationController::class, 'send'])->middleware('throttle:60,1,v1-messages-send')->name('messages.send');
    Route::post('messages/{conversation}/read', [ConversationController::class, 'markRead'])->name('messages.read');
    Route::post('messages/{conversation}/archive', [ConversationController::class, 'archive'])->name('messages.archive');
    Route::get('messages/{conversation}/attachments/{message}', [ConversationController::class, 'attachment'])->name('messages.attachment');
    // Invoices & payments
    Route::get('invoices/create', [InvoiceController::class, 'create'])->name('invoices.create');
    Route::post('invoices', [InvoiceController::class, 'store'])->name('invoices.store');
    Route::get('invoices/{invoice}/edit', [InvoiceController::class, 'edit'])->name('invoices.edit');
    Route::put('invoices/{invoice}', [InvoiceController::class, 'update'])->name('invoices.update');
    Route::post('invoices/{invoice}/issue', [InvoiceController::class, 'issue'])->name('invoices.issue');
    Route::post('invoices/{invoice}/void', [InvoiceController::class, 'void'])->name('invoices.void');
    Route::post('invoices/{invoice}/payments', [InvoiceController::class, 'recordPayment'])->middleware('throttle:30,1,v1-invoice-payments')->name('invoices.payments.store');
    Route::get('invoices/{invoice}/pdf', [InvoiceController::class, 'pdf'])->name('invoices.pdf');
    Route::get('payments/{payment}/receipt', [InvoiceController::class, 'receipt'])->name('payments.receipt');
    // AI assistant
    Route::get('ai', [AiController::class, 'index'])->name('ai.index');
    Route::post('ai/run', [AiController::class, 'run'])->middleware('throttle:20,1,v1-ai-run')->name('ai.run');
    // Analytics (same plan gate and numbers as the web page)
    Route::get('analytics', AnalyticsController::class)->name('analytics.index');
    // Legal Tools & Resources (docs/Modules/Legal-Tools.md): calculators, saved calculations, dictionary, statute library, guides.
    Route::prefix('legal-tools')->name('legal-tools.')->group(function () {
        Route::get('/', [LegalToolController::class, 'index'])->name('index');
        Route::get('calculations', [SavedCalculationController::class, 'index'])->name('calculations.index');
        Route::post('calculations', [SavedCalculationController::class, 'store'])->middleware('throttle:30,1,v1-legal-tools-calculations-store')->name('calculations.store');
        Route::get('calculations/{calculation}', [SavedCalculationController::class, 'show'])->name('calculations.show');
        Route::put('calculations/{calculation}', [SavedCalculationController::class, 'update'])->middleware('throttle:30,1,v1-legal-tools-calculations-update')->name('calculations.update');
        Route::post('calculations/{calculation}/duplicate', [SavedCalculationController::class, 'duplicate'])->middleware('throttle:30,1,v1-legal-tools-calculations-duplicate')->name('calculations.duplicate');
        Route::delete('calculations/{calculation}', [SavedCalculationController::class, 'destroy'])->name('calculations.destroy');
        Route::get('calculations/{calculation}/pdf', [SavedCalculationController::class, 'pdf'])->middleware('throttle:20,1,v1-legal-tools-calculations-pdf')->name('calculations.pdf');
        Route::get('dictionary', [LegalLibraryController::class, 'dictionary'])->name('dictionary');
        Route::get('dictionary/{term}', [LegalLibraryController::class, 'term'])->name('terms.show');
        Route::get('library', [LegalLibraryController::class, 'library'])->name('library');
        Route::get('library/{act}', [LegalLibraryController::class, 'act'])->name('acts.show');
        Route::get('library/{act}/sections/{section}', [LegalLibraryController::class, 'section'])->name('sections.show');
        Route::get('guides/{guide}', [LegalLibraryController::class, 'guide'])->name('guides.show');
        Route::get('{tool}', [LegalToolController::class, 'show'])->where('tool', '[a-z0-9-]+')->name('show');
        Route::post('{tool}/calculate', [LegalToolController::class, 'calculate'])->where('tool', '[a-z0-9-]+')->middleware('throttle:60,1,v1-legal-tools-calculate')->name('calculate');
        Route::post('{tool}/pdf', [LegalToolController::class, 'pdf'])->where('tool', '[a-z0-9-]+')->middleware('throttle:20,1,v1-legal-tools-pdf')->name('pdf');
    });
});

// Advocate's own public profile + verification (web /profile, account type lawyer only).
Route::middleware(['auth:sanctum', 'api.active', 'verified', 'account:lawyer', 'workspace', 'api.web'])->prefix('workspace/profile')->name('web.lawyer.')->group(function () {
    Route::get('/', [LawyerProfileController::class, 'edit'])->name('profile.edit');
    Route::put('steps/{step}', [LawyerProfileController::class, 'update'])->name('profile.update');
    Route::post('photo', [LawyerProfileController::class, 'photo'])->name('profile.photo');
    Route::get('verification', [VerificationController::class, 'show'])->name('verification.show');
    Route::post('verification/documents', [VerificationController::class, 'upload'])->middleware('throttle:30,1,v1-verification-upload')->name('verification.upload');
    Route::delete('verification/documents/{document}', [VerificationController::class, 'destroyDocument'])->name('verification.documents.destroy');
    Route::get('verification/documents/{document}', [VerificationController::class, 'download'])->name('verification.documents.download');
    Route::post('verification/submit', [VerificationController::class, 'submit'])->name('verification.submit');
});

Route::middleware(['auth:sanctum', 'api.active', 'verified', 'account:client', 'api.web'])->prefix('client')->name('web.portal.')->group(function () {
    Route::post('documents', [PortalController::class, 'upload'])->middleware('throttle:20,1,v1-portal-upload')->name('documents.store');
    Route::get('documents/{document}/download', [PortalController::class, 'download'])->name('documents.download');
    Route::get('invoices/{invoice}/pdf', [PortalController::class, 'invoicePdf'])->name('invoices.pdf');
    Route::get('receipts/{payment}', [PortalController::class, 'receipt'])->name('receipts.show');
    Route::post('lawyers/{lawyer:slug}/reviews', [PortalController::class, 'review'])->middleware('throttle:5,1,v1-portal-review')->name('reviews.store');
    Route::get('messages', [ConversationController::class, 'index'])->name('messages.index');
    Route::post('messages', [ConversationController::class, 'store'])->name('messages.store');
    Route::post('messages/read-all', [ConversationController::class, 'markAllRead'])->name('messages.read-all');
    Route::get('messages/{conversation}', [ConversationController::class, 'show'])->name('messages.show');
    Route::post('messages/{conversation}', [ConversationController::class, 'send'])->middleware('throttle:60,1,v1-portal-messages-send')->name('messages.send');
    Route::post('messages/{conversation}/read', [ConversationController::class, 'markRead'])->name('messages.read');
    Route::get('messages/{conversation}/attachments/{message}', [ConversationController::class, 'attachment'])->name('messages.attachment');
});

// Reported judgments: public (a signed-in user's plan decides PDF download, as on the web).
Route::middleware(['throttle:120,1,v1-judgments', 'api.web'])->name('web.')->group(function () {
    Route::get('judgments', [ReportedJudgmentController::class, 'index'])->name('judgments.index');
    Route::get('judgments/{judgment:slug}', [ReportedJudgmentController::class, 'show'])->name('judgments.show');
    Route::get('judgments/{judgment:slug}/pdf', [ReportedJudgmentController::class, 'viewPdf'])->name('judgments.pdf');
    Route::get('judgments/{judgment:slug}/pdf/download', [ReportedJudgmentController::class, 'downloadPdf'])->middleware('throttle:60,1,v1-judgments-download')->name('judgments.pdf.download');
    // Articles: public to read (signed in or not), like the website.
    Route::get('articles', [ArticleController::class, 'index'])->name('articles.index');
    Route::get('articles/{article:slug}', [ArticleController::class, 'show'])->name('articles.show');
});

Route::middleware(['auth:sanctum', 'api.active', 'api.web'])->name('web.')->group(function () {
    Route::post('articles/{article:slug}/comments', [ArticleController::class, 'comment'])->middleware('throttle:10,1,v1-article-comments')->name('articles.comments.store');
    Route::post('articles/{article:slug}/like', [ArticleController::class, 'like'])->middleware('throttle:30,1,v1-article-like')->name('articles.like');
});
