<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote')->hourly();

Artisan::command('logs:purge-expired', function () {
    $days = max(1, (int) config('logging.api_log_retention_days', 30));
    $cutoff = now()->subDays($days)->getTimestamp();
    $deleted = 0;

    $directories = [
        storage_path('logs'),
        base_path('api-log'),
        public_path('api-log'),
        public_path('public/api-log'),
    ];

    foreach ($directories as $dir) {
        if (! File::isDirectory($dir)) {
            continue;
        }

        foreach (File::allFiles($dir) as $file) {
            if ($file->getFilename() === '.gitignore') {
                continue;
            }

            if ($file->getMTime() < $cutoff) {
                File::delete($file->getPathname());
                $deleted++;
            }
        }

        // Remove empty subdirectories deepest-first
        $subDirs = collect(File::directories($dir));
        while ($subDirs->isNotEmpty()) {
            $next = collect();
            $candidates = [];
            foreach ($subDirs as $subDir) {
                $children = File::directories($subDir);
                if (! empty($children)) {
                    $next = $next->merge($children);
                }
                $candidates[] = $subDir;
            }
            foreach ($candidates as $candidate) {
                if (File::isDirectory($candidate) && count(File::allFiles($candidate)) === 0 && count(File::directories($candidate)) === 0) {
                    File::deleteDirectory($candidate);
                }
            }
            $subDirs = $next;
        }
    }

    $this->info("Purged {$deleted} log file(s) older than {$days} days.");
})->purpose('Delete application and API log files recursively older than the configured retention period');

Schedule::command('logs:purge-expired')->daily();

Artisan::command('activity-logs:prune', function () {
    $days = max(1, (int) config('logging.activity_log_retention_days', 30));
    $cutoff = now()->subDays($days);

    $adminDeleted = \App\Models\AdminActivityLog::where('created_at', '<', $cutoff)->delete();
    $businessDeleted = \App\Models\BusinessActivityLog::where('created_at', '<', $cutoff)->delete();

    $this->info("Pruned {$adminDeleted} admin and {$businessDeleted} business activity logs older than {$days} days.");
})->purpose('Delete admin and business activity logs older than the configured retention period');

Schedule::command('activity-logs:prune')->daily();

Artisan::command('retention:prune-data', function () {
    $bookDays = max(1, (int) config('logging.book_access_log_retention_days', 90));
    $contactDays = max(1, (int) config('logging.contact_us_retention_days', 180));
    $sessionDays = max(1, (int) config('logging.session_retention_days', 7));

    $bookDeleted = 0;
    if (\Illuminate\Support\Facades\Schema::hasTable('book_access_logs')) {
        $bookDeleted = \Illuminate\Support\Facades\DB::table('book_access_logs')
            ->where('created_at', '<', now()->subDays($bookDays))
            ->delete();
    }

    $sessionsDeleted = 0;
    if (\Illuminate\Support\Facades\Schema::hasTable('sessions')) {
        $sessionsDeleted = \Illuminate\Support\Facades\DB::table('sessions')
            ->where('last_activity', '<', now()->subDays($sessionDays)->getTimestamp())
            ->delete();
    }

    $contactDeleted = 0;
    if (\Illuminate\Support\Facades\Schema::hasTable('contact_us')) {
        $contactDeleted = \Illuminate\Support\Facades\DB::table('contact_us')
            ->where('created_at', '<', now()->subDays($contactDays))
            ->delete();
    }

    $this->info("Pruned {$bookDeleted} book access logs, {$sessionsDeleted} expired sessions, and {$contactDeleted} contact submissions.");
})->purpose('Enforce GDPR storage limitation on access logs, sessions, and aged support messages');

Schedule::command('retention:prune-data')->daily();

Artisan::command('coaching:expire-holds', function (\App\Services\CoachingBookingService $bookingService) {
    $expired = $bookingService->expireStaleHolds();
    $this->info("Expired {$expired} coaching hold(s).");
})->purpose('Release expired 15-minute coaching payment holds');

Schedule::command('coaching:expire-holds')->everyMinute();

Artisan::command('coaching:roll-availability', function (\App\Services\CoachingCalendarService $calendarService) {
    $created = $calendarService->rollAvailabilityForward();
    $this->info("Rolled availability forward: {$created} day(s) opened.");
})->purpose('Roll coach availability forward 60 days ahead');

Schedule::command('coaching:roll-availability')->weekly();

Artisan::command('coaching:send-reminders', function () {
    $now = now();
    $sent = 0;

    $confirmed = \App\Models\CoachingBooking::query()
        ->with(['user', 'session', 'request', 'coach'])
        ->where('booking_status', 'confirmed')
        ->where('starts_at', '>', $now)
        ->get();

    foreach ($confirmed as $booking) {
        $hoursUntil = $now->diffInMinutes($booking->starts_at, false) / 60;
        $title = $booking->session?->title ?? $booking->request?->topic_title ?? 'Coaching Session';

        if ($hoursUntil <= 72 && $hoursUntil > 24 && ! $booking->reminder_3d_sent_at) {
            $booking->update(['reminder_3d_sent_at' => $now]);
            $sent++;
        } elseif ($hoursUntil <= 24 && $hoursUntil > 1 && ! $booking->reminder_24h_sent_at) {
            $booking->update(['reminder_24h_sent_at' => $now]);
            $sent++;
        } elseif ($hoursUntil <= 1 && $hoursUntil > 0 && ! $booking->reminder_1h_sent_at) {
            $booking->update(['reminder_1h_sent_at' => $now]);
            $sent++;
        }
    }

    $this->info("Processed {$sent} coaching reminder(s).");
})->purpose('Send 3-day, 24-hour, and 1-hour coaching reminders');

Schedule::command('coaching:send-reminders')->everyFifteenMinutes();
