@extends('layouts.app')
@include('partials.headerfiles')
@section('content')
<div class="container py-5">
    <div class="row justify-content-center">
        <div class="col-md-6">
            <div class="card shadow-sm">
                <div class="card-body text-center p-5">
                    <div class="text-success mb-3" style="font-size: 3rem;">
                        <i class="bi bi-check-circle-fill"></i>
                    </div>
                    <h2 class="mb-2">Payment Complete</h2>
                    <p class="text-muted">Your coaching booking is confirmed.</p>

                    @if($booking)
                        <div class="bg-light rounded p-3 text-start my-4">
                            <div><strong>Session:</strong> {{ $booking->session?->title ?? $booking->request?->topic_title ?? 'Coaching Session' }}</div>
                            <div><strong>Coach:</strong> {{ $booking->coach?->name }}</div>
                            <div><strong>Date &amp; Time:</strong> {{ $booking->starts_at->copy()->timezone('Europe/Zurich')->format('d M Y, H:i') }} (CET)</div>
                            <div><strong>Amount Paid:</strong> CHF {{ number_format((float) $booking->amount_chf, 2) }}</div>
                        </div>
                    @endif

                    <p class="small text-muted mb-0">You can now close this browser window and return to the NegoMaster app.</p>
                </div>
            </div>
        </div>
    </div>
</div>
@endsection

