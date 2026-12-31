<?php

namespace App\Http\Controllers\Web;

use App\General\General;
use App\Http\Controllers\Controller;
use App\Models\CoachingBooking;
use App\Models\CoachingPayment;
use App\Models\CoachingRequest;
use App\Services\CoachingBookingService;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\View\View;
use Stripe\StripeClient;
use Stripe\Webhook;

class CoachingPaymentController extends Controller
{
    public function __construct(
        protected CoachingBookingService $bookingService
    ) {}

    public function success(Request $request): View
    {
        $sessionId = $request->query('session_id');
        $payment = null;
        $booking = null;

        if ($sessionId) {
            $payment = CoachingPayment::query()
                ->with(['booking.session', 'booking.request', 'booking.coach'])
                ->where('stripe_checkout_session_id', $sessionId)
                ->first();

            if ($payment && $payment->status === 'pending' && config('services.stripe.secret')) {
                try {
                    $stripe = new StripeClient(config('services.stripe.secret'));
                    $session = $stripe->checkout->sessions->retrieve($sessionId);
                    if ($session->payment_status === 'paid') {
                        $this->markPaymentPaid($payment, $session->payment_intent ?? null, $session->toArray());
                    }
                } catch (\Throwable $e) {
                    // Webhook will reconcile asynchronously
                }
            }

            $booking = $payment?->booking;
        }

        return view('coaching.payment-success', compact('payment', 'booking'));
    }

    public function cancel(Request $request): View
    {
        if (! $request->hasValidSignature()) {
            abort(403, 'Invalid cancel link signature.');
        }

        $bookingId = $request->query('booking_id');
        $booking = $bookingId
            ? CoachingBooking::with(['session', 'request', 'coach'])->find($bookingId)
            : null;

        return view('coaching.payment-cancel', compact('booking'));
    }

    public function webhook(Request $request): Response
    {
        $payload = $request->getContent();
        $sigHeader = $request->header('Stripe-Signature', '');
        $secret = config('services.stripe.webhook_secret');

        if (empty($secret)) {
            return response('Webhook secret is not configured.', 500);
        }

        try {
            $event = Webhook::constructEvent($payload, $sigHeader, $secret);
        } catch (\Throwable $e) {
            return response('Invalid webhook signature.', 400);
        }

        $type = $event->type ?? '';
        $object = $event->data->object ?? null;

        if ($type === 'checkout.session.completed' && $object) {
            $payment = CoachingPayment::query()
                ->where('stripe_checkout_session_id', $object->id)
                ->first();

            if ($payment && $payment->status !== 'paid') {
                $this->markPaymentPaid(
                    $payment,
                    $object->payment_intent ?? null,
                    json_decode(json_encode($object), true) ?? []
                );
            }
        } elseif ($type === 'checkout.session.expired' && $object) {
            $payment = CoachingPayment::query()
                ->where('stripe_checkout_session_id', $object->id)
                ->first();

            if ($payment && $payment->status === 'pending') {
                $payment->update(['status' => 'expired']);
                $this->bookingService->expireStaleHolds();
            }
        }

        return response('Webhook handled', 200);
    }

    /**
     * @param  array<string, mixed>  $rawPayload
     */
    protected function markPaymentPaid(CoachingPayment $payment, ?string $paymentIntentId, array $rawPayload): void
    {
        $payment->update([
            'status' => 'paid',
            'stripe_payment_intent_id' => $paymentIntentId,
            'paid_at' => now(),
            'raw_payload' => $rawPayload,
        ]);

        $booking = $payment->booking;
        if ($booking) {
            $booking->update([
                'payment_status' => 'paid',
                'booking_status' => 'confirmed',
                'hold_expires_at' => null,
            ]);

            if ($booking->coaching_request_id) {
                CoachingRequest::query()
                    ->where('id', $booking->coaching_request_id)
                    ->update(['status' => 'confirmed']);
            }

            try {
                General::sendNotificationV1(
                    $booking->user_id,
                    'Coaching Booking Confirmed',
                    'Your payment is complete and your coaching session is confirmed.',
                    ['type' => 'coaching_confirmed', 'coaching_booking_id' => $booking->id]
                );
            } catch (\Throwable $e) {
                // Non-blocking push notification
            }
        }
    }
}
