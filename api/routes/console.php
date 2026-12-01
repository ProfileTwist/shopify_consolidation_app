<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// Per-connection job runner: ticks every 10s and dispatches each active
// connection's sync when its own interval has elapsed (sub-minute scheduling
// requires `php artisan schedule:work`).
Schedule::command('sync:due')
    ->everyTenSeconds()
    ->withoutOverlapping();

// Reconciliation safety-net: re-pull every active connection daily so any
// missed webhook/event self-heals. Per-partner cadence is handled by sync:due.
Schedule::command('shopify:sync')
    ->daily()
    ->withoutOverlapping();

// Privacy (GDPR) and app/uninstalled webhooks arrive on the webhooks SQS queue.
// Personal-data access log is kept for one year.
Schedule::call(fn () => \Illuminate\Support\Facades\DB::table('data_access_logs')->where('created_at', '<', now()->subYear())->delete())->daily()->name('data-access-logs:prune');
Schedule::command('shopify:process-webhooks')
    ->everyMinute()
    ->withoutOverlapping();
