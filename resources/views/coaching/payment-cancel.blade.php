@extends('layouts.app')
@include('partials.headerfiles')
@section('content')
<div class="container py-5">
    <div class="row justify-content-center">
        <div class="col-md-6">
            <div class="card shadow-sm">
                <div class="card-body text-center p-5">
                    <div class="text-warning mb-3" style="font-size: 3rem;">
                        <i class="bi bi-exclamation-triangle-fill"></i>
                    </div>
                    <h2 class="mb-2">Payment Not Completed</h2>
                    <p class="text-muted">
                        Your Stripe Checkout session was cancelled.
                        @if($booking && $booking->isHoldActive())
                            Your seat/slot is held until {{ $booking->hold_expires_at->copy()->timezone('Europe/Zurich')->format('H:i') }}.
                        @endif
                    </p>
                    <p class="small text-muted mb-0">Return to the NegoMaster app to retry payment before the hold expires.</p>
                </div>
            </div>
        </div>
    </div>
</div>
@endsection

