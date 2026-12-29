<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote')->hourly();

Artisan::command('logs:purge-expired', function () {
    $cutoff = now()->subDays(30)->getTimestamp();
    $deleted = 0;

    foreach ([storage_path('logs'), base_path('api-log')] as $dir) {
        if (! File::isDirectory($dir)) {
            continue;
        }

        foreach (File::files($dir) as $file) {
            if ($file->getFilename() === '.gitignore') {
                continue;
            }

            if ($file->getMTime() < $cutoff) {
                File::delete($file->getPathname());
                $deleted++;
            }
        }
    }

    $this->info("Purged {$deleted} log file(s) older than 30 days.");
})->purpose('Delete application and API log files older than 30 days');

Schedule::command('logs:purge-expired')->daily();

Artisan::command('activity-logs:prune', function () {
    $days = max(1, (int) env('ACTIVITY_LOG_RETENTION_DAYS', 30));
    $cutoff = now()->subDays($days);

    $adminDeleted = \App\Models\AdminActivityLog::where('created_at', '<', $cutoff)->delete();
    $businessDeleted = \App\Models\BusinessActivityLog::where('created_at', '<', $cutoff)->delete();

    $this->info("Pruned {$adminDeleted} admin and {$businessDeleted} business activity logs older than {$days} days.");
})->purpose('Delete admin and business activity logs older than the 30-day retention period');

Schedule::command('activity-logs:prune')->daily();
