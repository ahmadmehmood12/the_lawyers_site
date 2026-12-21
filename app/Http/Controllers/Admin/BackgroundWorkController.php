<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Services\Monitoring\BackgroundWorkReport;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Queue\Failed\FailedJobProviderInterface;
use Illuminate\Support\Facades\Artisan;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Admin, Scheduler & Queue: what is scheduled, whether it ran, how long it took and whether it failed,
 * plus queued jobs, workers and failed jobs. All figures are recorded runs, nothing estimated.
 */
class BackgroundWorkController extends Controller
{
    public const TABS = ['overview', 'tasks', 'runs', 'jobs', 'failed'];

    public function index(Request $request, BackgroundWorkReport $report): Response
    {
        $tab = in_array($request->query('tab'), self::TABS, true) ? $request->query('tab') : 'overview';
        $filters = array_filter($request->only(['tab', 'task', 'status', 'job', 'queue', 'search']), fn ($value) => is_string($value) && $value !== '');

        return Inertia::render('Admin/BackgroundWork', [
            'tab' => $tab,
            'filters' => $filters,
            'kpis' => $report->kpis(),
            'tasks' => in_array($tab, ['overview', 'tasks'], true) ? $report->tasks() : null,
            'charts' => $tab === 'overview' ? $report->charts() : null,
            'workers' => in_array($tab, ['overview', 'jobs'], true) ? $report->workers() : null,
            'jobTypes' => $tab === 'jobs' ? $report->jobTypes() : null,
            'taskRuns' => $tab === 'runs' ? $report->taskRuns($filters) : null,
            'taskNames' => $tab === 'runs' ? $report->taskNames() : null,
            'jobRuns' => $tab === 'jobs' ? $report->jobRuns($filters) : null,
            'jobNames' => $tab === 'jobs' ? $report->jobNames() : null,
            'queueNames' => in_array($tab, ['jobs', 'failed'], true) ? $report->queueNames() : null,
            'failedJobs' => $tab === 'failed' ? $report->failedJobs($filters) : null,
            'staleMinutes' => BackgroundWorkReport::STALE_RUN_MINUTES,
        ]);
    }

    /** Puts one failed job back on its queue (`queue:retry`). */
    public function retry(Request $request, FailedJobProviderInterface $failer, string $uuid): RedirectResponse
    {
        abort_unless($failer->find($uuid), 404);

        Artisan::call('queue:retry', ['id' => [$uuid]]);
        activity('admin')->causedBy($request->user())->withProperties(['uuid' => $uuid])->log('failed_job_retried');

        return back()->with('success', __('The job is back on its queue. A worker will pick it up.'));
    }

    /** Puts every failed job back on its queue. */
    public function retryAll(Request $request, FailedJobProviderInterface $failer): RedirectResponse
    {
        $count = count($failer->all());
        if ($count === 0) {
            return back()->with('error', __('There are no failed jobs to retry.'));
        }

        Artisan::call('queue:retry', ['id' => ['all']]);
        activity('admin')->causedBy($request->user())->withProperties(['count' => $count])->log('failed_jobs_retried');

        return back()->with('success', trans_choice('{1} :count failed job is back on its queue.|[2,*] :count failed jobs are back on their queues.', $count, ['count' => $count]));
    }

    /** Deletes one failed job without running it again (`queue:forget`). */
    public function forget(Request $request, FailedJobProviderInterface $failer, string $uuid): RedirectResponse
    {
        abort_unless($failer->find($uuid), 404);

        $failer->forget($uuid);
        activity('admin')->causedBy($request->user())->withProperties(['uuid' => $uuid])->log('failed_job_deleted');

        return back()->with('success', __('The failed job was deleted.'));
    }
}
