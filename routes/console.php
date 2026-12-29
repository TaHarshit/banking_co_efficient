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
