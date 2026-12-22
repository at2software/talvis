<?php

use App\Enums\Module;
use App\Services\SentinelTriggerService;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Schedule::command('webhooks:add-missing')->everyTenMinutes();
Schedule::command('cron:deliver-webhooks')->everyMinute()->withoutOverlapping();
Schedule::command('conversation:cleanup-drafts')->hourly();
Schedule::command('sanctum:prune-expired --hours=24')->daily();
Schedule::command('cron:update-lead-probability')->daily();
Schedule::command('cron:standing-orders')->daily();
Schedule::command('cron:cashflow')->daily();
Schedule::command('cron:fetch-bank-balance')->daily();
Schedule::command('cron:add-company-news-comments')->dailyAt('09:00')->runInBackground();
Schedule::command('cron:support-regression')->monthly();
Schedule::command('cron:linear-regression-forecast')->monthly();
Schedule::command('cron:monthly-stats')->monthly();
Schedule::command('vacation:update-status')->daily()->when(fn () => Module::Vacation->enabled());
Schedule::command('cron:m365-automatic-replies')->dailyAt('06:00')->when(fn () => Module::Vacation->enabled());
Schedule::command('cron:m365-secret-expiry')->dailyAt('08:00');
Schedule::command('cron:m365-mirror')->everyThirtyMinutes()->withoutOverlapping();
Schedule::command('assignments:reset-finished-projects')->daily();
Schedule::command('assignments:compute-timebased-averages')->daily();
Schedule::command('timetracker:reset-idle')->everyMinute();
Schedule::command('cron:chat-channel-headers')->hourly()->withoutOverlapping();
Schedule::command('git:detect-frameworks')->daily();
Schedule::command('git:detect-frameworks', ['--fresh'])->weekly();
Schedule::command('git:fetch-latest-framework-versions')->daily();
Schedule::command('cron:uptime-monitor')->everyFiveMinutes();
Schedule::command('cron:gitlab-audits')->everyFifteenMinutes();
Schedule::command('cron:mantis-issue-events')->everyFiveMinutes()->withoutOverlapping();
Schedule::command('cron:check-project-work-thresholds')->hourly();
Schedule::command('cron:check-invoice-item-thresholds')->hourly();
Schedule::command('ml:train-all')->weekly();
Schedule::command('cron:check-project-overrun-predictions')->daily();
Schedule::command('cron:refresh-customer-predictions')->daily();

foreach (['00:00', '08:00', '12:00', '17:00'] as $time) {
    Schedule::call(function () use ($time) {
        SentinelTriggerService::handleScheduleBasedTriggers($time);
    })->daily()->at($time)->when(fn () => Module::Sentinels->enabled());
}
