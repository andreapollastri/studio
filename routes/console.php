<?php

use App\Jobs\RefreshWorkspaces;
use App\Models\AuditLog;
use Illuminate\Support\Facades\Schedule;

if (config('studio.driver') === 'native') {
    Schedule::job(new RefreshWorkspaces)->everyMinute()->withoutOverlapping();
    // the domains of Administration → Domains: still pointing here?
    Schedule::command('studio:check-domains')->dailyAt('05:30');
}

// Tools → Backups: the schedules due this minute start their runs on the backups queue
Schedule::command('studio:backups')->everyMinute()->withoutOverlapping();

// Tools → Databases: old exports and imports' files go
Schedule::command('studio:database-transfers')->dailyAt('04:40');

// The audit log keeps its entries for AUDIT_RETENTION_DAYS days (GDPR): the older ones go every night.
Schedule::command('model:prune', ['--model' => [AuditLog::class]])->dailyAt('03:30');
