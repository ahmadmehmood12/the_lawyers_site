<?php

use App\Http\Controllers\Shared\ConversationController;
use App\Http\Controllers\Workspace\ActivityController;
use App\Http\Controllers\Workspace\AiController;
use App\Http\Controllers\Workspace\AnalyticsController;
use App\Http\Controllers\Workspace\AppointmentController;
use App\Http\Controllers\Workspace\ArticleController;
use App\Http\Controllers\Workspace\BillingController;
use App\Http\Controllers\Workspace\CaseController;
use App\Http\Controllers\Workspace\ClientController;
use App\Http\Controllers\Workspace\DashboardController;
use App\Http\Controllers\Workspace\DiaryController;
use App\Http\Controllers\Workspace\DocumentController;
use App\Http\Controllers\Workspace\DraftController;
use App\Http\Controllers\Workspace\ExpenseController;
use App\Http\Controllers\Workspace\HearingController;
use App\Http\Controllers\Workspace\InvoiceController;
use App\Http\Controllers\Workspace\LawyerProfileController;
use App\Http\Controllers\Workspace\LegalFormController;
use App\Http\Controllers\Workspace\LegalTools\LegalLibraryController;
use App\Http\Controllers\Workspace\LegalTools\LegalToolController;
use App\Http\Controllers\Workspace\LegalTools\SavedCalculationController;
use App\Http\Controllers\Workspace\OrganizationSettingsController;
use App\Http\Controllers\Workspace\ReportedJudgmentController;
use App\Http\Controllers\Workspace\TaskController;
use App\Http\Controllers\Workspace\TeamController;
use App\Http\Controllers\Workspace\TimeEntryController;
use App\Http\Controllers\Workspace\VerificationController;
use Illuminate\Support\Facades\Route;

/*
| Workspace: lawyers and firm staff. `workspace` resolves the current
| organization; every controller then authorizes per record via policies.
*/
Route::middleware(['auth', 'verified', 'account:lawyer,staff', 'workspace'])->group(function () {
    Route::get('dashboard', DashboardController::class)->name('dashboard');
    Route::get('activity', [ActivityController::class, 'index'])->name('activity.index');
    Route::get('activity/recent', [ActivityController::class, 'recent'])->name('activity.recent');

    Route::post('clients/quick', [ClientController::class, 'quickStore'])->name('clients.quick-store');
    Route::resource('clients', ClientController::class);
    Route::post('clients/{client}/portal-invite', [ClientController::class, 'invitePortal'])->middleware('throttle:10,1')->name('clients.portal-invite');

    Route::resource('cases', CaseController::class)->except('destroy')->parameters(['cases' => 'case']);
    Route::put('cases/{case}/lawyers', [CaseController::class, 'updateLawyers'])->name('cases.lawyers.update');
    Route::post('cases/{case}/archive', [CaseController::class, 'archive'])->name('cases.archive');
    Route::post('cases/{case}/hearings', [HearingController::class, 'store'])->name('cases.hearings.store');
    Route::post('cases/{case}/expenses', [ExpenseController::class, 'store'])->name('cases.expenses.store');
    // Time tracker (docs/Modules/Cases.md#time).
    Route::post('cases/{case}/time/start', [TimeEntryController::class, 'start'])->name('cases.time.start');
    Route::post('cases/{case}/time', [TimeEntryController::class, 'store'])->name('cases.time.store');
    Route::post('time/{entry}/stop', [TimeEntryController::class, 'stop'])->name('time.stop');
    Route::put('time/{entry}', [TimeEntryController::class, 'update'])->name('time.update');
    Route::delete('time/{entry}', [TimeEntryController::class, 'destroy'])->name('time.destroy');
    Route::delete('expenses/{expense}', [ExpenseController::class, 'destroy'])->name('expenses.destroy');

    Route::put('hearings/{hearing}', [HearingController::class, 'update'])->name('hearings.update');
    Route::post('hearings/{hearing}/reschedule', [HearingController::class, 'reschedule'])->name('hearings.reschedule');
    Route::post('hearings/{hearing}/cancel', [HearingController::class, 'cancel'])->name('hearings.cancel');
    Route::post('hearings/{hearing}/outcome', [HearingController::class, 'outcome'])->name('hearings.outcome');
    Route::get('hearings-conflicts', [HearingController::class, 'conflicts'])->name('hearings.conflicts');

    Route::get('diary', [DiaryController::class, 'index'])->name('diary.index');
    Route::get('diary/pdf', [DiaryController::class, 'pdf'])->name('diary.pdf');
    Route::post('diary/entries', [DiaryController::class, 'storeEntry'])->name('diary.entries.store');
    Route::delete('diary/entries/{entry}', [DiaryController::class, 'destroyEntry'])->name('diary.entries.destroy');

    Route::get('tasks', [TaskController::class, 'index'])->name('tasks.index');
    Route::post('tasks', [TaskController::class, 'store'])->name('tasks.store');
    Route::put('tasks/{task}', [TaskController::class, 'update'])->name('tasks.update');
    Route::post('tasks/{task}/toggle', [TaskController::class, 'toggle'])->name('tasks.toggle');
    Route::post('tasks/{task}/calendar', [TaskController::class, 'updateCalendar'])->name('tasks.calendar');
    Route::post('tasks/{task}/status', [TaskController::class, 'status'])->name('tasks.status');

    Route::get('documents', [DocumentController::class, 'index'])->name('documents.index');
    Route::post('documents', [DocumentController::class, 'store'])->middleware('throttle:60,1')->name('documents.store');
    Route::get('documents/{document}', [DocumentController::class, 'show'])->name('documents.show');
    Route::put('documents/{document}', [DocumentController::class, 'update'])->name('documents.update');
    Route::delete('documents/{document}', [DocumentController::class, 'destroy'])->name('documents.destroy');
    Route::post('documents/{document}/versions', [DocumentController::class, 'addVersion'])->name('documents.versions.store');
    Route::get('documents/{document}/download/{version?}', [DocumentController::class, 'download'])->name('documents.download');
    Route::post('documents/{document}/shares', [DocumentController::class, 'share'])->name('documents.shares.store');
    Route::delete('document-shares/{share}', [DocumentController::class, 'revokeShare'])->name('documents.shares.destroy');
});

Route::middleware(['auth', 'verified', 'account:lawyer,staff', 'workspace'])->group(function () {
    Route::get('team', [TeamController::class, 'index'])->name('team.index');
    Route::post('team/invitations', [TeamController::class, 'invite'])->middleware('throttle:20,1')->name('team.invite');
    Route::delete('team/invitations/{invitation}', [TeamController::class, 'revokeInvitation'])->name('team.invitations.destroy');
    Route::put('team/members/{member}', [TeamController::class, 'update'])->name('team.members.update');
});

Route::middleware(['auth', 'verified', 'account:lawyer', 'workspace'])->prefix('profile')->name('lawyer.')->group(function () {
    Route::get('/', [LawyerProfileController::class, 'edit'])->name('profile.edit');
    Route::put('steps/{step}', [LawyerProfileController::class, 'update'])->name('profile.update');
    Route::post('photo', [LawyerProfileController::class, 'photo'])->name('profile.photo');
    Route::get('verification', [VerificationController::class, 'show'])->name('verification.show');
    Route::post('verification/documents', [VerificationController::class, 'upload'])->middleware('throttle:30,1')->name('verification.upload');
    Route::delete('verification/documents/{document}', [VerificationController::class, 'destroyDocument'])->name('verification.documents.destroy');
    Route::get('verification/documents/{document}', [VerificationController::class, 'download'])->name('verification.documents.download');
    Route::post('verification/submit', [VerificationController::class, 'submit'])->name('verification.submit');
});

Route::middleware(['auth', 'verified', 'account:lawyer,staff', 'workspace'])->group(function () {
    Route::get('messages', [ConversationController::class, 'index'])->name('messages.index');
    Route::post('messages', [ConversationController::class, 'store'])->name('messages.store');
    Route::get('messages/lawyers', [ConversationController::class, 'searchLawyers'])->middleware('throttle:120,1')->name('messages.lawyers');
    Route::post('messages/direct', [ConversationController::class, 'startDirect'])->middleware('throttle:30,1')->name('messages.direct');
    Route::post('messages/read-all', [ConversationController::class, 'markAllRead'])->name('messages.read-all');
    Route::get('messages/{conversation}', [ConversationController::class, 'show'])->name('messages.show');
    Route::post('messages/{conversation}', [ConversationController::class, 'send'])->middleware('throttle:60,1')->name('messages.send');
    Route::post('messages/{conversation}/read', [ConversationController::class, 'markRead'])->name('messages.read');
    Route::post('messages/{conversation}/archive', [ConversationController::class, 'archive'])->name('messages.archive');
    Route::get('messages/{conversation}/attachments/{message}', [ConversationController::class, 'attachment'])->name('messages.attachment');
});

Route::middleware(['auth', 'verified', 'account:lawyer,staff', 'workspace'])->group(function () {
    Route::get('appointments', [AppointmentController::class, 'index'])->name('appointments.index');
    Route::get('appointments/requests/recent', [AppointmentController::class, 'recent'])->middleware('throttle:120,1')->name('appointments.recent');
    Route::post('appointments', [AppointmentController::class, 'store'])->name('appointments.store');
    Route::post('appointments/{appointment}/status', [AppointmentController::class, 'transition'])->name('appointments.transition');
    Route::post('appointments/{appointment}/reschedule', [AppointmentController::class, 'reschedule'])->name('appointments.reschedule');
    Route::put('availability', [AppointmentController::class, 'updateAvailability'])->name('availability.update');
    Route::post('availability/holidays', [AppointmentController::class, 'storeHoliday'])->name('availability.holidays.store');
    Route::delete('availability/holidays/{holiday}', [AppointmentController::class, 'destroyHoliday'])->name('availability.holidays.destroy');
});

Route::middleware(['auth', 'verified', 'account:lawyer,staff', 'workspace'])->group(function () {
    Route::get('invoices/export', [InvoiceController::class, 'export'])->name('invoices.export');
    Route::resource('invoices', InvoiceController::class)->except('destroy');
    Route::post('invoices/{invoice}/issue', [InvoiceController::class, 'issue'])->name('invoices.issue');
    Route::post('invoices/{invoice}/void', [InvoiceController::class, 'void'])->name('invoices.void');
    Route::post('invoices/{invoice}/payments', [InvoiceController::class, 'recordPayment'])->middleware('throttle:30,1')->name('invoices.payments.store');
    Route::get('invoices/{invoice}/pdf', [InvoiceController::class, 'pdf'])->name('invoices.pdf');
    Route::post('payments/{payment}/refunds', [InvoiceController::class, 'refund'])->name('payments.refunds.store');
    Route::get('payments/{payment}/receipt', [InvoiceController::class, 'receipt'])->name('payments.receipt');
});

Route::middleware(['auth', 'verified', 'account:lawyer,staff', 'workspace'])->group(function () {
    // Wakalatnama and Power of Attorney forms (docs/Modules/Legal-Drafting.md#forms).
    Route::get('legal-forms', [LegalFormController::class, 'index'])->name('legal-forms.index');
    Route::get('legal-forms/{form}', [LegalFormController::class, 'show'])->name('legal-forms.show');
    Route::get('legal-forms/{form}/prefill', [LegalFormController::class, 'prefill'])->middleware('throttle:60,1')->name('legal-forms.prefill');
    Route::post('legal-forms/{form}', [LegalFormController::class, 'store'])->name('legal-forms.store');

    // Legal Tools & Resources (docs/Modules/Legal-Tools.md): calculators, saved calculations, dictionary, statute library, guides.
    Route::prefix('legal-tools')->name('legal-tools.')->group(function () {
        Route::get('/', [LegalToolController::class, 'index'])->name('index');
        Route::get('calculations', [SavedCalculationController::class, 'index'])->name('calculations.index');
        Route::post('calculations', [SavedCalculationController::class, 'store'])->middleware('throttle:30,1')->name('calculations.store');
        Route::get('calculations/{calculation}', [SavedCalculationController::class, 'show'])->name('calculations.show');
        Route::put('calculations/{calculation}', [SavedCalculationController::class, 'update'])->middleware('throttle:30,1')->name('calculations.update');
        Route::post('calculations/{calculation}/duplicate', [SavedCalculationController::class, 'duplicate'])->middleware('throttle:30,1')->name('calculations.duplicate');
        Route::delete('calculations/{calculation}', [SavedCalculationController::class, 'destroy'])->name('calculations.destroy');
        Route::get('calculations/{calculation}/pdf', [SavedCalculationController::class, 'pdf'])->middleware('throttle:20,1')->name('calculations.pdf');
        Route::get('dictionary', [LegalLibraryController::class, 'dictionary'])->name('dictionary');
        Route::get('dictionary/{term}', [LegalLibraryController::class, 'term'])->name('terms.show');
        Route::get('library', [LegalLibraryController::class, 'library'])->name('library');
        Route::get('library/{act}', [LegalLibraryController::class, 'act'])->name('acts.show');
        Route::get('library/{act}/sections/{section}', [LegalLibraryController::class, 'section'])->name('sections.show');
        Route::get('guides/{guide}', [LegalLibraryController::class, 'guide'])->name('guides.show');
        Route::get('{tool}', [LegalToolController::class, 'show'])->where('tool', '[a-z0-9-]+')->name('show');
        Route::post('{tool}/calculate', [LegalToolController::class, 'calculate'])->where('tool', '[a-z0-9-]+')->middleware('throttle:60,1')->name('calculate');
        Route::post('{tool}/pdf', [LegalToolController::class, 'pdf'])->where('tool', '[a-z0-9-]+')->middleware('throttle:20,1')->name('pdf');
    });
    Route::get('drafts', [DraftController::class, 'index'])->name('drafts.index');
    Route::get('drafts/create', [DraftController::class, 'create'])->name('drafts.create');
    Route::post('drafts', [DraftController::class, 'store'])->name('drafts.store');
    Route::get('drafts/{draft}', [DraftController::class, 'edit'])->name('drafts.edit');
    Route::put('drafts/{draft}', [DraftController::class, 'update'])->name('drafts.update');
    Route::post('drafts/{draft}/status', [DraftController::class, 'status'])->name('drafts.status');
    Route::post('drafts/{draft}/versions/{version}/restore', [DraftController::class, 'restore'])->whereNumber('version')->name('drafts.restore');
    Route::get('drafts/{draft}/export/{format}', [DraftController::class, 'export'])->name('drafts.export');
    Route::post('drafts/{draft}/attach', [DraftController::class, 'attach'])->name('drafts.attach');
});

Route::middleware(['auth', 'verified', 'account:lawyer,staff', 'workspace'])->group(function () {
    Route::get('ai', [AiController::class, 'index'])->name('ai.index');
    Route::post('ai/run', [AiController::class, 'run'])->middleware('throttle:20,1')->name('ai.run');
    Route::get('analytics', AnalyticsController::class)->name('analytics.index');
    Route::get('settings/organization', [OrganizationSettingsController::class, 'show'])->name('settings.organization');
    Route::put('settings/organization', [OrganizationSettingsController::class, 'update'])->name('settings.organization.update');
    Route::post('settings/organization/logo', [OrganizationSettingsController::class, 'updateLogo'])->name('settings.organization.logo.update');
    Route::delete('settings/organization/logo', [OrganizationSettingsController::class, 'removeLogo'])->name('settings.organization.logo.destroy');
    Route::put('settings/reminders', [OrganizationSettingsController::class, 'updateReminders'])->name('settings.reminders.update');
    Route::post('settings/plan', [OrganizationSettingsController::class, 'changePlan'])->name('settings.plan');

    Route::get('billing', [BillingController::class, 'index'])->name('billing.index');
    Route::post('billing/checkout', [BillingController::class, 'checkout'])->middleware('throttle:20,1')->name('billing.checkout');
    Route::post('billing/manual', [BillingController::class, 'manual'])->middleware('throttle:10,1')->name('billing.manual');
    Route::get('billing/return', [BillingController::class, 'return'])->name('billing.return');
});

Route::middleware(['auth', 'verified', 'account:lawyer', 'workspace'])->group(function () {
    Route::get('my-articles', [ArticleController::class, 'index'])->name('lawyer.articles.index');
    Route::get('my-articles/create', [ArticleController::class, 'create'])->name('lawyer.articles.create');
    Route::get('my-articles/{article:id}/edit', [ArticleController::class, 'edit'])->name('lawyer.articles.edit');
    Route::post('my-articles', [ArticleController::class, 'save'])->name('lawyer.articles.store');
    Route::put('my-articles/{article:id}', [ArticleController::class, 'save'])->name('lawyer.articles.update');
    Route::post('reviews/{review}/respond', [ArticleController::class, 'respond'])->name('lawyer.reviews.respond');
    Route::get('judgments', [ReportedJudgmentController::class, 'index'])->name('judgments.workspace.index');
    Route::get('judgments/{judgment:slug}', [ReportedJudgmentController::class, 'show'])->name('judgments.workspace.show');
});
