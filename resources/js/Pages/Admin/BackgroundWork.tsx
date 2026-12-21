import { router, usePoll } from '@inertiajs/react';
import { Activity, AlertTriangle, CalendarClock, CheckCircle2, Clock, Cpu, Eye, Hourglass, Inbox, ListChecks, RefreshCw, RotateCcw, Server, Timer, Trash2, XCircle } from 'lucide-react';
import { useState, type ReactNode } from 'react';
import { Alert, Badge, Button, Card, CardBody, CardHeader, ConfirmAction, DataTable, EmptyState, Modal, PageHeader, Select, Stat, Tabs, TrendChart, type Tone } from '@/Components/ui';
import AppLayout from '@/Layouts/AppLayout';
import { formatDate, formatDateTime, formatDuration, formatNumber, formatRelative } from '@/lib/format';
import { useLocale, useT } from '@/lib/i18n';
import type { Paginated } from '@/types';

type TaskRun = { id: number; task: string; description: string | null; expression: string; status: string; started_at: string | null; finished_at: string | null; duration_ms: number | null; exit_code: number | null; exception: string | null; host: string | null; output?: string | null };
type Task = {
    id?: string; key: string; description: string | null; expression: string; frequency: string; timezone: string; without_overlapping: boolean; on_one_server: boolean;
    next_due: string | null; previous_due: string | null; last_run: TaskRun | null; last_success_at: string | null;
    runs_7d: number; failures_7d: number; skipped_7d: number; avg_ms: number | null; max_ms: number | null; health: 'ok' | 'running' | 'failing' | 'missed' | 'waiting';
};
type JobRun = { id: number; uuid: string | null; job: string; job_short: string; connection: string; queue: string | null; attempt: number; status: string; started_at: string | null; finished_at: string | null; duration_ms: number | null; exception: string | null; host: string | null };
type JobType = { id?: string; job: string; job_short: string; runs: number; failed: number; released: number; avg_ms: number | null; max_ms: number | null; last_at: string | null };
type Worker = { id: number; host: string; pid: number; connection: string; queue: string | null; jobs_processed: number; started_at: string | null; last_seen_at: string | null; stopped_at: string | null; online: boolean };
type FailedJob = { id: string; uuid: string | null; job: string; job_short: string; connection: string; queue: string | null; attempts: number | null; message: string; trace: string; failed_at: string | null };
type QueueState = { connection: string; driver: string; available: boolean; pending: number | null; delayed: number | null; reserved: number | null; oldest_pending_at: string | null; queues: { id?: string; queue: string; pending: number; delayed: number; reserved: number; oldest_pending_at: string | null }[] };
type Kpis = {
    scheduler: { last_tick: string | null; running: boolean };
    tasks: { defined: number; healthy: number; failing: number; missed: number };
    task_runs_24h: { total: number; failed: number; avg_ms: number | null };
    workers: { online: number; last_seen: string | null };
    queue: QueueState;
    jobs_24h: { processed: number; failed: number; released: number; avg_ms: number | null; max_ms: number | null };
    failed_jobs: number | null;
    last_job_at: string | null;
};
type Charts = { task_days: { date: string; success: number; failed: number }[]; job_hours: { hour: string; processed: number; failed: number; released: number }[] };

type Props = {
    tab: 'overview' | 'tasks' | 'runs' | 'jobs' | 'failed';
    filters: Record<string, string>;
    kpis: Kpis;
    tasks: Task[] | null;
    charts: Charts | null;
    workers: Worker[] | null;
    jobTypes: JobType[] | null;
    taskRuns: Paginated<TaskRun> | null;
    taskNames: string[] | null;
    jobRuns: Paginated<JobRun> | null;
    jobNames: string[] | null;
    queueNames: string[] | null;
    failedJobs: Paginated<FailedJob> | null;
    staleMinutes: number;
};

const runTones: Record<string, Tone> = { success: 'green', processed: 'green', running: 'blue', processing: 'blue', failed: 'red', interrupted: 'amber', released: 'amber', skipped: 'neutral' };
const healthTones: Record<Task['health'], Tone> = { ok: 'green', running: 'blue', failing: 'red', missed: 'red', waiting: 'neutral' };

export default function BackgroundWork(props: Props) {
    const { tab, filters, kpis } = props;
    const t = useT();
    const { locale } = useLocale();
    usePoll(30000, {}, { keepAlive: false });

    const { runLabels } = useLabels();
    const ago = (iso: string | null) => (iso ? formatRelative(iso, locale) : t('Never'));

    const visit = (changes: Record<string, string | undefined>) => {
        const query = { ...filters, ...changes };
        Object.keys(query).forEach((key) => !query[key] && delete query[key]);
        router.get(route('admin.background-work.index'), query, { preserveState: true, preserveScroll: true, replace: true });
    };
    const tabHref = (key: string) => route('admin.background-work.index', key === 'overview' ? {} : { tab: key });

    const queue = kpis.queue;
    const workersDown = kpis.workers.online === 0 && (queue.pending ?? 0) > 0;

    return (
        <AppLayout title={t('Scheduler & Queue')} area="admin" wide>
            <PageHeader
                title={t('Scheduler & Queue')}
                description={t('What is scheduled, whether it ran, how long it took and whether it failed. Every figure is a recorded run; the page refreshes every 30 seconds.')}
                actions={<Button variant="secondary" icon={<RefreshCw className="size-4" />} onClick={() => router.reload()}>{t('Refresh')}</Button>}
            />

            <div className="mb-6 space-y-3">
                {!kpis.scheduler.running && (
                    <Alert tone="danger" title={kpis.scheduler.last_tick ? t('The scheduler has stopped') : t('The scheduler has not run yet')}>
                        {kpis.scheduler.last_tick
                            ? t('schedule:run last started :time. Check the cron line "* * * * * php artisan schedule:run" on the server.', { time: formatDateTime(kpis.scheduler.last_tick, locale) })
                            : t('No schedule:run has been recorded since this page was installed. Check the cron line "* * * * * php artisan schedule:run" on the server.')}
                    </Alert>
                )}
                {workersDown && (
                    <Alert tone="warning" title={t('Jobs are waiting but no worker is online')}>
                        {t('Start the queue worker (Supervisor program laravel-worker). Waiting since :time.', { time: formatDateTime(queue.oldest_pending_at, locale) })}
                    </Alert>
                )}
                {kpis.tasks.missed > 0 && (
                    <Alert tone="warning" title={t(':count scheduled task(s) missed their last run', { count: kpis.tasks.missed })}>
                        {t('They were due but no run was recorded. Open the Scheduled tasks tab to see which.')}
                    </Alert>
                )}
            </div>

            <div className="mb-6 grid gap-3 sm:grid-cols-2 xl:grid-cols-4">
                <Stat icon={<Timer />} label={t('Scheduler')} tone={kpis.scheduler.running ? 'green' : 'red'}
                    value={kpis.scheduler.running ? t('Running') : t('Not running')}
                    hint={t('Last tick :ago', { ago: ago(kpis.scheduler.last_tick) })} />
                <Stat icon={<CalendarClock />} label={t('Scheduled tasks')} href={tabHref('tasks')} tone={kpis.tasks.failing + kpis.tasks.missed > 0 ? 'red' : 'navy'}
                    value={formatNumber(kpis.tasks.defined, locale)}
                    hint={t(':healthy healthy · :failing failing · :missed missed', { healthy: kpis.tasks.healthy, failing: kpis.tasks.failing, missed: kpis.tasks.missed })} />
                <Stat icon={<ListChecks />} label={t('Task runs, last 24 hours')} href={tabHref('runs')} tone={kpis.task_runs_24h.failed > 0 ? 'red' : 'navy'}
                    value={formatNumber(kpis.task_runs_24h.total, locale)}
                    hint={t(':failed failed · average :avg', { failed: kpis.task_runs_24h.failed, avg: formatDuration(kpis.task_runs_24h.avg_ms) })} />
                <Stat icon={<Server />} label={t('Queue workers online')} tone={kpis.workers.online > 0 ? 'green' : 'red'}
                    value={formatNumber(kpis.workers.online, locale)}
                    hint={t('Last heartbeat :ago', { ago: ago(kpis.workers.last_seen) })} />
                <Stat icon={<Inbox />} label={t('Jobs waiting')} href={tabHref('jobs')} tone={(queue.pending ?? 0) > 50 ? 'gold' : 'navy'}
                    value={queue.available ? formatNumber(queue.pending, locale) : '—'}
                    hint={queue.available
                        ? t(':delayed delayed · :reserved in progress', { delayed: queue.delayed ?? 0, reserved: queue.reserved ?? 0 })
                        : t('Queue driver ":driver" cannot be inspected', { driver: queue.driver })} />
                <Stat icon={<Hourglass />} label={t('Oldest waiting job')} tone={queue.oldest_pending_at && Date.now() - new Date(queue.oldest_pending_at).getTime() > 600_000 ? 'red' : 'navy'}
                    value={queue.oldest_pending_at ? formatRelative(queue.oldest_pending_at, locale) : t('None')}
                    hint={t('How long the next job has waited for a worker')} />
                <Stat icon={<CheckCircle2 />} label={t('Jobs processed, last 24 hours')} href={tabHref('jobs')}
                    value={formatNumber(kpis.jobs_24h.processed, locale)}
                    hint={t('average :avg · slowest :max', { avg: formatDuration(kpis.jobs_24h.avg_ms), max: formatDuration(kpis.jobs_24h.max_ms) })} />
                <Stat icon={<XCircle />} label={t('Failed jobs')} href={tabHref('failed')} tone={(kpis.failed_jobs ?? 0) > 0 ? 'red' : 'green'}
                    value={kpis.failed_jobs === null ? '—' : formatNumber(kpis.failed_jobs, locale)}
                    hint={t(':count failed in the last 24 hours · :released retried', { count: kpis.jobs_24h.failed, released: kpis.jobs_24h.released })} />
            </div>

            <Tabs className="mb-6" active={tab} tabs={[
                { key: 'overview', label: t('Overview'), href: tabHref('overview') },
                { key: 'tasks', label: t('Scheduled tasks'), href: tabHref('tasks'), count: kpis.tasks.defined },
                { key: 'runs', label: t('Task run history'), href: tabHref('runs') },
                { key: 'jobs', label: t('Queued jobs'), href: tabHref('jobs') },
                { key: 'failed', label: t('Failed jobs'), href: tabHref('failed'), count: kpis.failed_jobs ?? undefined },
            ]} />

            {tab === 'overview' && props.charts && props.tasks && (
                <div className="space-y-6">
                    <div className="grid gap-6 xl:grid-cols-2">
                        <Card>
                            <CardHeader title={t('Scheduled task runs, last 14 days')} />
                            <CardBody>
                                <TrendChart area emptyLabel={t('No runs recorded yet')}
                                    buckets={props.charts.task_days.map((d) => ({ label: formatDate(d.date, locale, { day: 'numeric', month: 'short' }), from: d.date, to: d.date }))}
                                    series={[
                                        { key: 'success', label: t('Succeeded'), values: props.charts.task_days.map((d) => d.success), color: 'var(--viz-3)' },
                                        { key: 'failed', label: t('Failed'), values: props.charts.task_days.map((d) => d.failed), color: 'var(--viz-6)' },
                                    ]} />
                            </CardBody>
                        </Card>
                        <Card>
                            <CardHeader title={t('Queued jobs per hour, last 24 hours')} />
                            <CardBody>
                                <TrendChart area emptyLabel={t('No jobs recorded yet')}
                                    buckets={props.charts.job_hours.map((h) => ({ label: h.hour.slice(11), from: h.hour, to: h.hour }))}
                                    series={[
                                        { key: 'processed', label: t('Processed'), values: props.charts.job_hours.map((h) => h.processed), color: 'var(--viz-3)' },
                                        { key: 'failed', label: t('Failed'), values: props.charts.job_hours.map((h) => h.failed), color: 'var(--viz-6)' },
                                        { key: 'released', label: t('Released for retry'), values: props.charts.job_hours.map((h) => h.released), color: 'var(--viz-4)', dashed: true },
                                    ]} />
                            </CardBody>
                        </Card>
                    </div>
                    <Card>
                        <CardHeader title={t('Scheduled tasks')} description={t('Last run of each task in routes/console.php. Click a task for its full history.')} />
                        <TasksTable tasks={props.tasks} compact />
                    </Card>
                    <div className="grid gap-6 xl:grid-cols-2">
                        <QueuesCard queue={queue} />
                        <WorkersCard workers={props.workers ?? []} />
                    </div>
                </div>
            )}

            {tab === 'tasks' && props.tasks && (
                <Card>
                    <CardHeader title={t('Scheduled tasks')} description={t('Times are shown in your browser’s time zone; each task runs in the time zone listed under its schedule.')} />
                    <TasksTable tasks={props.tasks} />
                </Card>
            )}

            {tab === 'runs' && props.taskRuns && (
                <Card>
                    <DataTable rows={props.taskRuns} filters={filters} searchPlaceholder={t('Search task or error…')}
                        toolbar={<>
                            <Select aria-label={t('Task')} wrapperClassName="w-64" value={filters.task ?? ''} placeholder={t('All tasks')}
                                options={(props.taskNames ?? []).map((name) => ({ value: name, label: name }))}
                                onChange={(e) => visit({ task: e.target.value || undefined })} />
                            <Select aria-label={t('Status')} wrapperClassName="w-44" value={filters.status ?? ''} placeholder={t('All statuses')}
                                options={['success', 'failed', 'running', 'skipped'].map((s) => ({ value: s, label: runLabels[s] }))}
                                onChange={(e) => visit({ status: e.target.value || undefined })} />
                        </>}
                        empty={t('No task runs recorded yet. Runs appear here once schedule:run has started a task.')}
                        columns={[
                            { key: 'started_at', label: t('Started'), render: (r) => <When iso={r.started_at} /> },
                            { key: 'task', label: t('Task'), render: (r) => <TaskName name={r.task} description={r.description} /> },
                            { key: 'status', label: t('Status'), render: (r) => <RunBadge status={r.status} /> },
                            { key: 'duration_ms', label: t('Duration'), render: (r) => <span className="whitespace-nowrap tabular-nums">{formatDuration(r.duration_ms)}</span> },
                            { key: 'exit_code', label: t('Exit code'), hideOnMobile: true, render: (r) => <span className="font-mono text-xs">{r.exit_code ?? '—'}</span> },
                            { key: 'host', label: t('Server'), hideOnMobile: true, render: (r) => <span className="text-xs text-navy-500">{r.host ?? '—'}</span> },
                            { key: 'details', label: '', render: (r) => <RunDetails title={r.task} rows={[[t('Started'), formatDateTime(r.started_at, locale)], [t('Finished'), formatDateTime(r.finished_at, locale)], [t('Duration'), formatDuration(r.duration_ms)], [t('Exit code'), String(r.exit_code ?? '—')], [t('Server'), r.host ?? '—']]} error={r.exception} output={r.output} /> },
                        ]} />
                </Card>
            )}

            {tab === 'jobs' && props.jobRuns && (
                <div className="space-y-6">
                    <div className="grid gap-6 xl:grid-cols-2">
                        <QueuesCard queue={queue} />
                        <WorkersCard workers={props.workers ?? []} />
                    </div>
                    <Card>
                        <CardHeader title={t('Jobs by type, last 7 days')} />
                        <DataTable rows={props.jobTypes ?? []} searchable={false} rowKey={(r) => r.job} rowHref={(r) => route('admin.background-work.index', { tab: 'jobs', job: r.job })}
                            empty={t('No jobs recorded yet.')}
                            columns={[
                                { key: 'job', label: t('Job'), render: (r) => <span title={r.job} className="font-medium">{r.job_short}</span> },
                                { key: 'runs', label: t('Attempts'), render: (r) => <span className="tabular-nums">{formatNumber(r.runs, locale)}</span> },
                                { key: 'failed', label: t('Failed'), render: (r) => <span className={r.failed > 0 ? 'font-semibold text-red-700 tabular-nums dark:text-red-300' : 'tabular-nums'}>{formatNumber(r.failed, locale)}</span> },
                                { key: 'released', label: t('Retried'), hideOnMobile: true, render: (r) => <span className="tabular-nums">{formatNumber(r.released, locale)}</span> },
                                { key: 'avg_ms', label: t('Average'), render: (r) => <span className="tabular-nums">{formatDuration(r.avg_ms)}</span> },
                                { key: 'max_ms', label: t('Slowest'), hideOnMobile: true, render: (r) => <span className="tabular-nums">{formatDuration(r.max_ms)}</span> },
                                { key: 'last_at', label: t('Last run'), hideOnMobile: true, render: (r) => <When iso={r.last_at} /> },
                            ]} />
                    </Card>
                    <Card>
                        <CardHeader title={t('Job attempts')} description={t('One row per attempt. Only the job’s name and timing are kept, never its data.')} />
                        <DataTable rows={props.jobRuns} filters={filters} searchPlaceholder={t('Search job, ID or error…')}
                            toolbar={<>
                                <Select aria-label={t('Job')} wrapperClassName="w-64" value={filters.job ?? ''} placeholder={t('All jobs')}
                                    options={(props.jobNames ?? []).map((name) => ({ value: name, label: name.split('\\').pop() ?? name }))}
                                    onChange={(e) => visit({ job: e.target.value || undefined })} />
                                <Select aria-label={t('Queue')} wrapperClassName="w-36" value={filters.queue ?? ''} placeholder={t('All queues')}
                                    options={(props.queueNames ?? []).map((name) => ({ value: name, label: name }))}
                                    onChange={(e) => visit({ queue: e.target.value || undefined })} />
                                <Select aria-label={t('Status')} wrapperClassName="w-44" value={filters.status ?? ''} placeholder={t('All statuses')}
                                    options={['processed', 'failed', 'released', 'processing'].map((s) => ({ value: s, label: runLabels[s] }))}
                                    onChange={(e) => visit({ status: e.target.value || undefined })} />
                            </>}
                            empty={t('No job attempts recorded yet. They appear here once a queue worker processes a job.')}
                            columns={[
                                { key: 'started_at', label: t('Started'), render: (r) => <When iso={r.started_at} /> },
                                { key: 'job', label: t('Job'), render: (r) => <div><p className="font-medium" title={r.job}>{r.job_short}</p><p className="font-mono text-[11px] text-navy-500">{r.uuid?.slice(0, 8) ?? '—'}</p></div> },
                                { key: 'queue', label: t('Queue'), hideOnMobile: true, render: (r) => <span className="text-xs">{r.queue ?? '—'} <span className="text-navy-400">({r.connection})</span></span> },
                                { key: 'attempt', label: t('Attempt'), hideOnMobile: true, render: (r) => <span className="tabular-nums">{r.attempt}</span> },
                                { key: 'status', label: t('Status'), render: (r) => <RunBadge status={r.status} /> },
                                { key: 'duration_ms', label: t('Duration'), render: (r) => <span className="whitespace-nowrap tabular-nums">{formatDuration(r.duration_ms)}</span> },
                                { key: 'details', label: '', render: (r) => r.exception ? <RunDetails title={r.job_short} rows={[[t('Job'), r.job], [t('Job ID'), r.uuid ?? '—'], [t('Started'), formatDateTime(r.started_at, locale)], [t('Duration'), formatDuration(r.duration_ms)], [t('Server'), r.host ?? '—']]} error={r.exception} /> : null },
                            ]} />
                    </Card>
                </div>
            )}

            {tab === 'failed' && (
                props.failedJobs ? (
                    <Card>
                        <CardHeader title={t('Failed jobs')} description={t('Jobs that used up their attempts. Retry puts a job back on its queue; failed jobs older than 30 days are deleted automatically.')}
                            actions={props.failedJobs.total > 0 && (
                                <ConfirmAction href={route('admin.background-work.retry-all')} tone="primary" title={t('Retry every failed job?')}
                                    description={t('All :count failed jobs go back on their queues and run again. Make sure the cause of the failure is fixed first.', { count: kpis.failed_jobs ?? 0 })}
                                    confirmLabel={t('Retry all')}
                                    trigger={(open) => <Button size="sm" variant="secondary" icon={<RotateCcw className="size-4" />} onClick={open}>{t('Retry all')}</Button>} />
                            )} />
                        <DataTable rows={props.failedJobs} filters={filters} rowKey={(r) => r.id} searchPlaceholder={t('Search job, ID or error…')}
                            toolbar={(props.queueNames ?? []).length > 0 && (
                                <Select aria-label={t('Queue')} wrapperClassName="w-36" value={filters.queue ?? ''} placeholder={t('All queues')}
                                    options={(props.queueNames ?? []).map((name) => ({ value: name, label: name }))}
                                    onChange={(e) => visit({ queue: e.target.value || undefined })} />
                            )}
                            empty={t('No failed jobs. Everything that was queued has run.')}
                            columns={[
                                { key: 'failed_at', label: t('Failed'), render: (r) => <When iso={r.failed_at} /> },
                                { key: 'job', label: t('Job'), render: (r) => <div><p className="font-medium" title={r.job}>{r.job_short}</p><p className="font-mono text-[11px] text-navy-500">{r.uuid?.slice(0, 8) ?? r.id}</p></div> },
                                { key: 'queue', label: t('Queue'), hideOnMobile: true, render: (r) => <span className="text-xs">{r.queue ?? '—'} <span className="text-navy-400">({r.connection})</span></span> },
                                { key: 'message', label: t('Error'), render: (r) => <p className="max-w-md text-xs break-words text-red-700 dark:text-red-300">{r.message}</p> },
                                {
                                    key: 'actions', label: '', render: (r) => (
                                        <div className="flex items-center justify-end gap-1">
                                            <RunDetails title={r.job_short} rows={[[t('Job'), r.job], [t('Job ID'), r.uuid ?? '—'], [t('Queue'), `${r.queue ?? '—'} (${r.connection})`], [t('Failed'), formatDateTime(r.failed_at, locale)]]} error={r.trace} />
                                            {r.uuid && <>
                                                <Button size="sm" variant="ghost" aria-label={t('Retry')} title={t('Retry')} onClick={() => router.post(route('admin.background-work.retry', r.uuid as string), {}, { preserveScroll: true })}><RotateCcw className="size-4" /></Button>
                                                <ConfirmAction href={route('admin.background-work.forget', r.uuid)} method="delete" title={t('Delete this failed job?')} description={t('It will not run again.')} confirmLabel={t('Delete')}
                                                    trigger={(open) => <Button size="sm" variant="ghost" aria-label={t('Delete')} title={t('Delete')} onClick={open}><Trash2 className="size-4" /></Button>} />
                                            </>}
                                        </div>
                                    ),
                                },
                            ]} />
                    </Card>
                ) : (
                    <Card><EmptyState icon={<XCircle />} title={t('Failed jobs are not stored in the database')} description={t('Set QUEUE_FAILED_DRIVER to database-uuids to list and retry them here.')} /></Card>
                )
            )}
        </AppLayout>
    );
}

function useLabels() {
    const t = useT();
    const runLabels: Record<string, string> = {
        success: t('Succeeded'), processed: t('Processed'), running: t('Running'), processing: t('Processing'), failed: t('Failed'),
        interrupted: t('Interrupted'), released: t('Released for retry'), skipped: t('Skipped'),
    };
    const healthLabels: Record<Task['health'], string> = { ok: t('Healthy'), running: t('Running now'), failing: t('Last run failed'), missed: t('Missed its run'), waiting: t('No run recorded yet') };
    return { runLabels, healthLabels };
}

function RunBadge({ status }: { status: string }) {
    const { runLabels } = useLabels();
    return <Badge tone={runTones[status] ?? 'neutral'}>{runLabels[status] ?? status}</Badge>;
}

function When({ iso }: { iso: string | null }) {
    const { locale } = useLocale();
    if (!iso) return <span className="text-navy-400">—</span>;
    return (
        <span className="whitespace-nowrap" title={formatDateTime(iso, locale)}>
            {formatDateTime(iso, locale)}
            <span className="block text-xs text-navy-500">{formatRelative(iso, locale)}</span>
        </span>
    );
}

function TaskName({ name, description }: { name: string; description: string | null }) {
    return (
        <div className="min-w-0">
            {description && <p className="font-medium">{description}</p>}
            <code className="text-xs break-all text-navy-600 dark:text-navy-300">{name}</code>
        </div>
    );
}

function TasksTable({ tasks, compact = false }: { tasks: Task[]; compact?: boolean }) {
    const t = useT();
    const { locale } = useLocale();
    const { healthLabels } = useLabels();
    return (
        <DataTable rows={tasks} searchable={false} rowKey={(r) => r.key} rowHref={(r) => route('admin.background-work.index', { tab: 'runs', task: r.key })}
            empty={t('No tasks are scheduled.')}
            columns={[
                {
                    key: 'task', label: t('Task'), render: (r) => (
                        <div>
                            <TaskName name={r.key} description={r.description} />
                            {!compact && (r.without_overlapping || r.on_one_server) && (
                                <div className="mt-1 flex flex-wrap gap-1">
                                    {r.without_overlapping && <Badge>{t('No overlap')}</Badge>}
                                    {r.on_one_server && <Badge>{t('One server')}</Badge>}
                                </div>
                            )}
                        </div>
                    ),
                },
                { key: 'frequency', label: t('Schedule'), render: (r) => <div className="whitespace-nowrap"><p>{r.frequency}</p><p className="font-mono text-[11px] text-navy-500">{r.expression} · {r.timezone}</p></div> },
                {
                    key: 'last_run', label: t('Last run'), render: (r) => r.last_run ? (
                        <div className="space-y-1">
                            <RunBadge status={r.last_run.status} />
                            <p className="text-xs whitespace-nowrap text-navy-500" title={formatDateTime(r.last_run.started_at, locale)}>{formatRelative(r.last_run.started_at, locale)}</p>
                        </div>
                    ) : <span className="text-xs text-navy-400">{t('Never')}</span>,
                },
                { key: 'duration', label: t('Took'), render: (r) => <div className="whitespace-nowrap tabular-nums"><p>{formatDuration(r.last_run?.duration_ms)}</p>{!compact && <p className="text-xs text-navy-500">{t('avg :avg · max :max', { avg: formatDuration(r.avg_ms), max: formatDuration(r.max_ms) })}</p>}</div> },
                { key: 'next_due', label: t('Next run'), render: (r) => <div className="whitespace-nowrap"><p>{formatDateTime(r.next_due, locale)}</p><p className="text-xs text-navy-500">{formatRelative(r.next_due, locale)}</p></div> },
                ...(!compact ? [
                    { key: 'week', label: t('Last 7 days'), hideOnMobile: true, render: (r: Task) => <p className="text-xs whitespace-nowrap">{t(':runs runs · :failed failed · :skipped skipped', { runs: r.runs_7d, failed: r.failures_7d, skipped: r.skipped_7d })}</p> },
                    { key: 'last_success_at', label: t('Last success'), hideOnMobile: true, render: (r: Task) => <span className="text-xs whitespace-nowrap">{r.last_success_at ? formatDateTime(r.last_success_at, locale) : t('Never')}</span> },
                ] : []),
                { key: 'health', label: t('Health'), render: (r) => <Badge tone={healthTones[r.health]} icon={r.health === 'missed' || r.health === 'failing' ? <AlertTriangle className="size-3" /> : undefined}>{healthLabels[r.health]}</Badge> },
            ]} />
    );
}

function QueuesCard({ queue }: { queue: QueueState }) {
    const t = useT();
    const { locale } = useLocale();
    return (
        <Card>
            <CardHeader title={t('Queues right now')} description={t('Connection :connection (:driver)', { connection: queue.connection, driver: queue.driver })} />
            {!queue.available ? (
                <CardBody><p className="text-sm text-navy-500">{t('Only the database queue driver can be inspected here.')}</p></CardBody>
            ) : queue.queues.length === 0 ? (
                <EmptyState icon={<Inbox />} title={t('Nothing is waiting')} description={t('Every queued job has been picked up.')} />
            ) : (
                <DataTable rows={queue.queues} searchable={false} rowKey={(r) => r.queue}
                    columns={[
                        { key: 'queue', label: t('Queue'), render: (r) => <span className="font-medium">{r.queue}</span> },
                        { key: 'pending', label: t('Waiting'), render: (r) => <span className="tabular-nums">{formatNumber(r.pending, locale)}</span> },
                        { key: 'delayed', label: t('Delayed'), render: (r) => <span className="tabular-nums">{formatNumber(r.delayed, locale)}</span> },
                        { key: 'reserved', label: t('In progress'), render: (r) => <span className="tabular-nums">{formatNumber(r.reserved, locale)}</span> },
                        { key: 'oldest_pending_at', label: t('Oldest waiting'), render: (r) => <span className="text-xs">{r.oldest_pending_at ? formatRelative(r.oldest_pending_at, locale) : '—'}</span> },
                    ]} />
            )}
        </Card>
    );
}

function WorkersCard({ workers }: { workers: Worker[] }) {
    const t = useT();
    const { locale } = useLocale();
    return (
        <Card>
            <CardHeader title={t('Queue workers')} description={t('queue:work processes seen in the last 6 hours (heartbeat every 30 seconds; each restarts hourly).')} />
            {workers.length === 0 ? (
                <EmptyState icon={<Cpu />} title={t('No worker has reported yet')} description={t('Workers appear here after they are restarted with this version (php artisan queue:restart).')} />
            ) : (
                <DataTable rows={workers} searchable={false}
                    columns={[
                        { key: 'host', label: t('Worker'), render: (r) => <div><p className="font-medium">{r.host}</p><p className="font-mono text-[11px] text-navy-500">pid {r.pid} · {r.queue || 'default'}</p></div> },
                        { key: 'online', label: t('Status'), render: (r) => <Badge tone={r.online ? 'green' : r.stopped_at ? 'neutral' : 'red'} icon={<Activity className="size-3" />}>{r.online ? t('Online') : r.stopped_at ? t('Stopped') : t('Not responding')}</Badge> },
                        { key: 'jobs_processed', label: t('Jobs'), render: (r) => <span className="tabular-nums">{formatNumber(r.jobs_processed, locale)}</span> },
                        { key: 'started_at', label: t('Up since'), hideOnMobile: true, render: (r) => <span className="text-xs">{formatRelative(r.started_at, locale)}</span> },
                        { key: 'last_seen_at', label: t('Last seen'), render: (r) => <span className="text-xs">{formatRelative(r.last_seen_at, locale)}</span> },
                    ]} />
            )}
        </Card>
    );
}

function RunDetails({ title, rows, error, output }: { title: string; rows: [string, ReactNode][]; error?: string | null; output?: string | null }) {
    const t = useT();
    const [open, setOpen] = useState(false);
    return (
        <>
            <Button size="sm" variant="ghost" aria-label={t('Details')} title={t('Details')} onClick={() => setOpen(true)}><Eye className="size-4" /></Button>
            <Modal open={open} onClose={() => setOpen(false)} title={title}>
                <dl className="grid grid-cols-[auto_1fr] gap-x-4 gap-y-1.5 text-sm">
                    {rows.map(([label, value]) => (
                        <div key={label} className="contents">
                            <dt className="text-navy-500">{label}</dt>
                            <dd className="break-all text-navy-900 dark:text-navy-100">{value}</dd>
                        </div>
                    ))}
                </dl>
                {error && <Block label={t('Error')} text={error} tone="red" />}
                {output && <Block label={t('Output')} text={output} />}
                {!error && !output && <p className="mt-4 flex items-center gap-1.5 text-sm text-navy-500"><Clock className="size-4" />{t('Nothing was printed.')}</p>}
            </Modal>
        </>
    );
}

function Block({ label, text, tone }: { label: string; text: string; tone?: 'red' }) {
    return (
        <div className="mt-4">
            <p className="mb-1 text-xs font-semibold text-navy-600 dark:text-navy-300">{label}</p>
            <pre dir="ltr" className={`max-h-72 overflow-auto rounded-lg p-3 text-[11px] leading-relaxed whitespace-pre-wrap ${tone === 'red' ? 'bg-red-50 text-red-900 dark:bg-red-950/40 dark:text-red-200' : 'bg-navy-50 text-navy-800 dark:bg-navy-950 dark:text-navy-200'}`}>{text}</pre>
        </div>
    );
}
