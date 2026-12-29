@extends('layouts.app')
@include('partials.headerfiles')
@include('partials.footerfiles')
@section('content')
    @include('partials.navbar')
    @include('partials.sidebar')
    <main id="main" class="main">
        <div class="pagetitle mb-4 d-flex flex-wrap justify-content-between align-items-center gap-2">
            <div>
                <h1>Attendees</h1>
                <p class="form-text text-muted mb-0">
                    Count and list per session. The app shows the live count. Export to CSV for the coach.
                </p>
            </div>
            <a href="{{ route('admin.coaching.attendees.export_csv', ['session_id' => $sessionId]) }}" class="btn btn-outline-primary">
                <i class="bi bi-download"></i> Export CSV
            </a>
        </div>

        <!-- KPI Summary Cards -->
        <div class="row g-3 mb-4">
            <div class="col-md-3">
                <div class="card mb-0">
                    <div class="card-body py-3">
                        <div class="text-muted small">{{ $featuredSeminar ? $featuredSeminar->title . ' seats' : 'Next seminar seats' }}</div>
                        <div class="fs-3 fw-bold">
                            {{ $featuredSeminar ? ($featuredSeminar->taken_seats . ' / ' . $featuredSeminar->capacity) : '0 / 0' }}
                        </div>
                    </div>
                </div>
            </div>
            <div class="col-md-3">
                <div class="card mb-0">
                    <div class="card-body py-3">
                        <div class="text-muted small">Paid sessions (this month)</div>
                        <div class="fs-3 fw-bold">CHF {{ number_format((float) $paidTotal, 0) }}</div>
                    </div>
                </div>
            </div>
            <div class="col-md-3">
                <div class="card mb-0">
                    <div class="card-body py-3">
                        <div class="text-muted small">Waitlist</div>
                        <div class="fs-3 fw-bold">{{ $waitlistCount }}</div>
                    </div>
                </div>
            </div>
            <div class="col-md-3">
                <div class="card mb-0">
                    <div class="card-body py-3">
                        <div class="text-muted small">Payment pending</div>
                        <div class="fs-3 fw-bold">{{ $paymentPendingCount }}</div>
                    </div>
                </div>
            </div>
        </div>

        <div class="card mb-3">
            <div class="card-body py-3">
                <form method="GET" action="{{ route('admin.coaching.attendees.index') }}" class="d-flex align-items-center gap-2">
                    <label class="fw-semibold mb-0">Filter by session:</label>
                    <select name="session_id" class="form-select form-select-sm w-auto" onchange="this.form.submit()">
                        <option value="">All sessions &amp; 1-to-1 bookings</option>
                        @foreach($sessions as $s)
                            <option value="{{ $s->id }}" {{ (string) $sessionId === (string) $s->id ? 'selected' : '' }}>
                                {{ $s->title }} ({{ $s->starts_at->copy()->timezone('Europe/Zurich')->format('d M Y') }})
                            </option>
                        @endforeach
                    </select>
                </form>
            </div>
        </div>

        <div class="card">
            <div class="card-body pt-3">
                <div class="table-responsive">
                    <table class="table align-middle">
                        <thead>
                            <tr>
                                <th>Member</th>
                                <th>Session / Topic</th>
                                <th>Reserved</th>
                                <th>Payment</th>
                                <th>Reminder</th>
                            </tr>
                        </thead>
                        <tbody>
                            @forelse($bookings as $booking)
                                <tr>
                                    <td>
                                        <strong>{{ $booking->user?->name }} {{ $booking->user?->surname }}</strong>
                                        <span class="d-block small text-muted">{{ $booking->user?->email }}</span>
                                    </td>
                                    <td>
                                        {{ $booking->session?->title ?? $booking->request?->topic_title ?? 'Coaching' }},
                                        {{ $booking->starts_at->copy()->timezone('Europe/Zurich')->format('d M H:i') }}
                                    </td>
                                    <td>{{ $booking->created_at->format('d M') }}</td>
                                    <td>
                                        @if($booking->payment_status === 'paid')
                                            <span class="badge bg-success">Paid on web (CHF {{ number_format((float) $booking->amount_chf, 0) }})</span>
                                        @elseif($booking->payment_status === 'free')
                                            <span class="badge bg-info text-dark">Free</span>
                                        @elseif($booking->booking_status === 'held' && $booking->hold_expires_at)
                                            <span class="badge bg-warning text-dark">Held until {{ $booking->hold_expires_at->copy()->timezone('Europe/Zurich')->format('H:i') }}</span>
                                        @else
                                            <span class="badge bg-secondary">{{ ucfirst($booking->payment_status) }}</span>
                                        @endif
                                    </td>
                                    <td>
                                        @if($booking->reminder_1h_sent_at)
                                            1 h sent
                                        @elseif($booking->reminder_24h_sent_at)
                                            24 h sent
                                        @elseif($booking->reminder_3d_sent_at)
                                            3 d sent
                                        @elseif($booking->booking_status === 'confirmed')
                                            Scheduled
                                        @else
                                            —
                                        @endif
                                    </td>
                                </tr>
                            @empty
                                <tr>
                                    <td colspan="5" class="text-center text-muted py-4">No attendees found.</td>
                                </tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </main>
@endsection

