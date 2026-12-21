<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Admin, Scheduler & Queue: one row per scheduled-task run and per queued-job attempt, plus a
 * heartbeat row per queue worker process. Written by App\Services\Monitoring\BackgroundWorkRecorder.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('scheduled_task_runs', function (Blueprint $table) {
            $table->id();
            $table->string('task', 191);
            $table->string('description', 255)->nullable();
            $table->string('expression', 64);
            $table->string('timezone', 64)->nullable();
            $table->string('status', 16)->default('running');
            $table->timestamp('started_at', 3);
            $table->timestamp('finished_at', 3)->nullable();
            $table->unsignedInteger('duration_ms')->nullable();
            $table->smallInteger('exit_code')->nullable();
            $table->text('output')->nullable();
            $table->text('exception')->nullable();
            $table->string('host', 120)->nullable();

            $table->index(['task', 'started_at']);
            $table->index(['status', 'started_at']);
            $table->index('started_at');
        });

        Schema::create('queue_job_runs', function (Blueprint $table) {
            $table->id();
            $table->string('uuid', 64)->nullable();
            $table->string('job', 191);
            $table->string('connection', 64);
            $table->string('queue', 120)->nullable();
            $table->unsignedSmallInteger('attempt')->default(1);
            $table->string('status', 16)->default('processing');
            $table->timestamp('started_at', 3);
            $table->timestamp('finished_at', 3)->nullable();
            $table->unsignedInteger('duration_ms')->nullable();
            $table->text('exception')->nullable();
            $table->string('host', 120)->nullable();

            $table->index('uuid');
            $table->index(['job', 'started_at']);
            $table->index(['status', 'started_at']);
            $table->index('started_at');
        });

        Schema::create('queue_workers', function (Blueprint $table) {
            $table->id();
            $table->string('host', 120);
            $table->unsignedInteger('pid');
            $table->string('connection', 64);
            $table->string('queue', 191)->nullable();
            $table->unsignedInteger('jobs_processed')->default(0);
            $table->timestamp('started_at');
            $table->timestamp('last_seen_at');
            $table->timestamp('stopped_at')->nullable();

            $table->unique(['host', 'pid']);
            $table->index('last_seen_at');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('queue_workers');
        Schema::dropIfExists('queue_job_runs');
        Schema::dropIfExists('scheduled_task_runs');
    }
};
