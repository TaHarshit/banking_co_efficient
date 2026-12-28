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
