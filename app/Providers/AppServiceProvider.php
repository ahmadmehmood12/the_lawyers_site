<?php

namespace App\Providers;

use App\Listeners\LogEmailDelivery;
use App\Models\Activity;
use App\Models\Organization;
use App\Notifications\Welcome;
use App\Services\Access\CurrentOrganization;
use App\Services\Access\OrganizationAccess;
use App\Services\Ai\AiProvider;
use App\Services\Ai\AnthropicProvider;
use App\Services\Ai\DisabledProvider;
use App\Services\Analytics\GoogleAnalytics;
use App\Services\Branding\BrandPalette;
use App\Services\Mail\MailSettings;
use App\Services\Messaging\MessagingService;
use App\Services\Monitoring\BackgroundWorkRecorder;
use Illuminate\Auth\Events\Login;
use Illuminate\Auth\Events\Logout;
use Illuminate\Auth\Events\Registered;
use Illuminate\Auth\Events\Verified;
use Illuminate\Console\Events\CommandStarting;
use Illuminate\Console\Events\ScheduledBackgroundTaskFinished;
use Illuminate\Console\Events\ScheduledTaskFailed;
use Illuminate\Console\Events\ScheduledTaskFinished;
use Illuminate\Console\Events\ScheduledTaskSkipped;
use Illuminate\Console\Events\ScheduledTaskStarting;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Notifications\Events\NotificationSent;
use Illuminate\Queue\Events\JobFailed;
use Illuminate\Queue\Events\JobProcessed;
use Illuminate\Queue\Events\JobProcessing;
use Illuminate\Queue\Events\JobReleasedAfterException;
use Illuminate\Queue\Events\Looping;
use Illuminate\Queue\Events\WorkerStopping;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Facades\View;
use Illuminate\Support\ServiceProvider;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Password;
use Inertia\ExceptionResponse;
use Inertia\Inertia;
use L5Swagger\GeneratorFactory;
use OpenApi\Analysers\AttributeAnnotationFactory;
use OpenApi\Analysers\DocBlockAnnotationFactory;
use OpenApi\Analysers\ReflectionAnalyser;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        // Per-request memoization of memberships and the current organization.
        $this->app->scoped(OrganizationAccess::class);
        $this->app->scoped(CurrentOrganization::class);
        // Collects this request's Google Analytics events (RecordGoogleAnalyticsEvents delivers them).
        $this->app->scoped(GoogleAnalytics::class);
        // One per process (never scoped: the queue worker resets scoped instances between jobs),
        // so a run's start and finish events meet.
        $this->app->singleton(BackgroundWorkRecorder::class);

        $this->app->bind(AiProvider::class, fn () => config('services.ai.provider') === 'anthropic' && config('services.ai.anthropic_key')
            ? new AnthropicProvider(config('services.ai.anthropic_key'), config('services.ai.model'), config('services.ai.max_tokens'))
            : new DisabledProvider);
    }

    public function boot(): void
    {
        // Swagger: read the docblock @OA annotations in app/Swagger (docs/API/API-Documentation.md). Set only
        // when docs are generated, because an object in config would break `php artisan config:cache`.
        $this->app->beforeResolving(GeneratorFactory::class, fn () => config(['l5-swagger.defaults.scanOptions.analyser' => new ReflectionAnalyser([new DocBlockAnnotationFactory, new AttributeAnnotationFactory])]));

        try {
            app(MailSettings::class)->apply();
        } catch (\Throwable) {
            // The settings table may not exist yet (migrations, early boot).
        }

        // Emails and PDFs take their colours from the brand palette (Admin, Settings, Branding) as concrete
        // hex values; a view that already received $brand (the admin preview) keeps its own.
        View::composer(['mail.*', 'pdf.*'], function ($view): void {
            if (! $view->offsetExists('brand')) {
                $view->with('brand', BrandPalette::current()->email());
            }
        });

        Model::preventSilentlyDiscardingAttributes(! $this->app->isProduction());

        Password::defaults(fn () => $this->app->isProduction()
            ? Password::min(10)->mixedCase()->numbers()->uncompromised()
            : Password::min(8));

        if ($this->app->isProduction()) {
            URL::forceScheme('https');
        }

        // Super admins pass every platform permission check (not organization-scoped ones).
        Gate::before(fn ($user, string $ability) => str_contains($ability, '.') && $user->isPlatformStaff() && $user->isSuperAdmin() ? true : null);

        Event::listen(Login::class, function (Login $event): void {
            $event->user->forceFill(['last_login_at' => now()])->saveQuietly();
            // Messages waiting for this user are now delivered (double grey tick).
            app(MessagingService::class)->markDelivered($event->user);
            activity('auth')->causedBy($event->user)->event('login')->tap(fn (Activity $a) => $a->setAttribute('organization_id', $event->user->current_organization_id))->log('login');
        });

        // Google Analytics sign_up / login (web and mobile API; docs/Features/Google-Analytics.md). A Login fired by a
        // "remember me" cookie on a page load is not a sign-in, so only submits and the Google callback count.
        Event::listen(Registered::class, function (Registered $event): void {
            app(GoogleAnalytics::class)->record('sign_up', ['method' => request()->routeIs('auth.google.callback', 'api.v1.auth.google') ? 'google' : 'email', 'account_type' => $event->user->account_type?->value]);
        });
        Event::listen(Login::class, function (Login $event): void {
            $request = request();
            $google = $request->routeIs('auth.google.callback', 'api.v1.auth.google');
            if ($request->isMethodSafe() && ! $google) {
                return;
            }
            $analytics = app(GoogleAnalytics::class);
            $params = ['method' => $google ? 'google' : 'email', 'account_type' => $event->user->account_type?->value];
            if ($event->user->wasRecentlyCreated) {
                $analytics->record('sign_up', $params);
            } elseif (! $analytics->has('sign_up')) {
                $analytics->record('login', $params);
            }
        });

        Event::listen(Logout::class, function (Logout $event): void {
            if ($event->user) {
                activity('auth')->causedBy($event->user)->event('logout')->tap(fn (Activity $a) => $a->setAttribute('organization_id', $event->user->current_organization_id))->log('logout');
            }
        });

        // Email delivery log (sent / failed) next to WhatsApp deliveries.
        // Welcome email once the address is confirmed (code, link or portal invitation).
        Event::listen(Verified::class, fn (Verified $event) => $event->user->notify(new Welcome));
        Event::listen(NotificationSent::class, [LogEmailDelivery::class, 'sent']);
        Event::listen(JobFailed::class, [LogEmailDelivery::class, 'failed']);

        // Admin, Scheduler & Queue: record every scheduled-task run, queued-job attempt and worker heartbeat.
        Event::listen(CommandStarting::class, [BackgroundWorkRecorder::class, 'schedulerTick']);
        Event::listen(ScheduledTaskStarting::class, [BackgroundWorkRecorder::class, 'taskStarting']);
        Event::listen(ScheduledTaskFinished::class, [BackgroundWorkRecorder::class, 'taskFinished']);
        Event::listen(ScheduledTaskFailed::class, [BackgroundWorkRecorder::class, 'taskFailed']);
        Event::listen(ScheduledTaskSkipped::class, [BackgroundWorkRecorder::class, 'taskSkipped']);
        Event::listen(ScheduledBackgroundTaskFinished::class, [BackgroundWorkRecorder::class, 'backgroundTaskFinished']);
        Event::listen(JobProcessing::class, [BackgroundWorkRecorder::class, 'jobProcessing']);
        Event::listen(JobProcessed::class, [BackgroundWorkRecorder::class, 'jobProcessed']);
        Event::listen(JobFailed::class, [BackgroundWorkRecorder::class, 'jobFailed']);
        Event::listen(JobReleasedAfterException::class, [BackgroundWorkRecorder::class, 'jobReleased']);
        Event::listen(Looping::class, [BackgroundWorkRecorder::class, 'workerLooping']);
        Event::listen(WorkerStopping::class, [BackgroundWorkRecorder::class, 'workerStopping']);

        // Stamp each audit entry with the organization it belongs to (firm activity feed scoping).
        Activity::creating(function (Activity $activity): void {
            // Where the action came from. Console runs (queue, scheduler, seeders) have no client.
            if (! app()->runningInConsole() && $activity->getAttribute('ip_address') === null) {
                $activity->setAttribute('ip_address', request()->ip());
                $activity->setAttribute('user_agent', Str::limit((string) request()->userAgent(), 250, ''));
            }

            if ($activity->getAttribute('organization_id') !== null || ! $activity->subject_type) {
                return;
            }
            $subject = $activity->subject;
            $activity->setAttribute('organization_id', $subject instanceof Organization ? $subject->id : $subject?->getAttribute('organization_id'));
        });

        /*
         * Render branded error pages for Inertia visits. Non-Inertia requests
         * fall through to resources/views/errors/*.blade.php. Validation (422)
         * is intentionally excluded so Inertia's error bag handling is untouched.
         */
        Inertia::handleExceptionsUsing(function (ExceptionResponse $response): ?ExceptionResponse {
            $status = $response->statusCode();

            if (! $response->request->inertia() || $status < 400 || $status === 422 || ($status >= 500 && config('app.debug'))) {
                return null;
            }

            $page = $response->render('Errors/Show', ['status' => $status]);

            // Shared props (site name, translations, user) need the session, which unmatched URLs never start.
            return $response->request->hasSession() ? $page->withSharedData() : $page;
        });
    }
}
