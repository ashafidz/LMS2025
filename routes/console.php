<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Schedule::command('orders:sync-pending')->everyFifteenMinutes()->withoutOverlapping();

// Shared hosting has no queue daemon: drain the database queue (verification / reset emails) once a minute.
Schedule::command('queue:work --stop-when-empty --tries=3 --max-time=50')->everyMinute()->withoutOverlapping(5);

// Antrean khusus penilaian Writing AI agar worker default tidak terhambat panggilan HTTP AI.
Schedule::command('queue:work --queue=ai --stop-when-empty --tries=1 --timeout=55 --max-time=50')->everyMinute()->withoutOverlapping(5);

Schedule::command('badges:award')->dailyAt('02:00')->withoutOverlapping();

Schedule::command('certificates:prune-files')->dailyAt('02:30')->withoutOverlapping();

Schedule::command('files:prune-course-media')->dailyAt('03:00')->withoutOverlapping();

// Point totals are a cache of the point history: rebuild any that drifted, report diamond balance drift (ADR-016).
Schedule::command('points:reconcile --fix')->dailyAt('01:45')->withoutOverlapping();

// Assessment: kirim attempt yang waktunya habis (part terakhir lewat deadline) walau browser siswa tertutup.
Schedule::command('assessments:close-expired')->everyMinute()->withoutOverlapping();
