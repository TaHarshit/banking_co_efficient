<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\CoachingBooking;
use App\Models\CoachingSession;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

class CoachingAttendeeController extends Controller
{
    public function index(Request $request): View
    {
        $sessionId = $request->query('session_id');
        $sessions = CoachingSession::query()->orderByDesc('starts_at')->get();

        $bookings = CoachingBooking::query()
            ->with(['user', 'session', 'request', 'coach', 'payments'])
            ->when($sessionId, fn ($q) => $q->where('coaching_session_id', $sessionId))
            ->orderByDesc('created_at')
            ->get();

        $paidTotal = CoachingBooking::query()
            ->where('payment_status', 'paid')
            ->whereMonth('created_at', now()->month)
            ->whereYear('created_at', now()->year)
            ->sum('amount_chf');

        $waitlistCount = CoachingBooking::query()
            ->where('booking_status', 'waitlisted')
            ->count();

        $paymentPendingCount = CoachingBooking::query()
            ->where('booking_status', 'held')
            ->where('hold_expires_at', '>', now())
            ->count();

        $featuredSeminar = CoachingSession::query()
            ->where('type', 'seminar')
            ->where('status', 'published')
            ->withCount(['activeBookings as taken_seats'])
            ->orderBy('starts_at')
            ->first();

        return view('admin.coaching.attendees.index', compact(
            'bookings',
            'sessions',
            'sessionId',
            'paidTotal',
            'waitlistCount',
            'paymentPendingCount',
            'featuredSeminar'
        ));
    }

    public function exportCsv(Request $request): StreamedResponse
    {
        $sessionId = $request->query('session_id');

        $bookings = CoachingBooking::query()
            ->with(['user', 'session', 'request', 'coach'])
            ->when($sessionId, fn ($q) => $q->where('coaching_session_id', $sessionId))
            ->orderBy('starts_at')
            ->get();

        $filename = 'coaching-attendees-'.now()->format('Y-m-d-His').'.csv';

        return response()->streamDownload(function () use ($bookings): void {
            $handle = fopen('php://output', 'w');
            fputcsv($handle, [
                'Member Name',
                'Member Email',
                'Session / Topic',
                'Coach',
                'Starts At (CET)',
                'Booking Status',
                'Payment Status',
                'Amount (CHF)',
                'Reserved At',
                'Reminder Status',
            ]);

            foreach ($bookings as $booking) {
                $title = $booking->session?->title
                    ?? $booking->request?->topic_title
                    ?? '1-to-1 Coaching';

                $reminder = $booking->reminder_1h_sent_at
                    ? '1h sent'
                    : ($booking->reminder_24h_sent_at
                        ? '24h sent'
                        : ($booking->reminder_3d_sent_at ? '3d sent' : 'Scheduled'));

                fputcsv($handle, array_map('sanitizeSpreadsheetCell', [
                    trim(($booking->user?->name ?? '').' '.($booking->user?->surname ?? '')),
                    $booking->user?->email ?? '',
                    $title,
                    $booking->coach?->name ?? '',
                    $booking->starts_at?->copy()->timezone('Europe/Zurich')->format('Y-m-d H:i'),
                    $booking->booking_status,
                    $booking->payment_status,
                    number_format((float) $booking->amount_chf, 2, '.', ''),
                    $booking->created_at?->format('Y-m-d H:i'),
                    $reminder,
                ]));
            }

            fclose($handle);
        }, $filename, [
            'Content-Type' => 'text/csv',
        ]);
    }
}
