<?php

namespace App\Services;

use App\Models\CoachingBooking;
use App\Models\CoachingPayment;
use App\Models\User;
use Illuminate\Support\Facades\URL;
use Stripe\StripeClient;

class CoachingStripeService
{
    public const HOLD_MINUTES = 15;

    /**
     * Create or retrieve an active Stripe Checkout Session URL for a held coaching booking.
     */
    public function createCheckoutSession(CoachingBooking $booking, User $user, string $title): CoachingPayment
    {
        $existingPending = CoachingPayment::query()
            ->where('coaching_booking_id', $booking->id)
            ->where('status', 'pending')
            ->latest()
            ->first();

        if ($existingPending && $existingPending->checkout_url && $booking->isHoldActive()) {
            return $existingPending;
        }

        $stripe = new StripeClient(config('services.stripe.secret'));

        $customerId = $user->stripe_customer_id;
        if (empty($customerId)) {
            $customer = $stripe->customers->create([
                'name' => trim($user->name.' '.($user->surname ?? '')),
                'email' => $user->email,
            ]);
            $customerId = $customer->id;
            $user->forceFill(['stripe_customer_id' => $customerId])->save();
        }

        $currency = strtolower(config('services.stripe.currency', 'CHF'));
        $unitAmount = (int) round(((float) $booking->amount_chf) * 100);

        $session = $stripe->checkout->sessions->create([
            'customer' => $customerId,
            'mode' => 'payment',
            'line_items' => [[
                'price_data' => [
                    'currency' => $currency,
                    'unit_amount' => $unitAmount,
                    'product_data' => [
                        'name' => $title,
                        'description' => 'Coaching booking on '.$booking->starts_at->format('d M Y, H:i'),
                    ],
                ],
                'quantity' => $booking->seat_count,
            ]],
            'success_url' => route('coaching.payment.success').'?session_id={CHECKOUT_SESSION_ID}',
            'cancel_url' => URL::signedRoute('coaching.payment.cancel', ['booking_id' => $booking->id]),
            'metadata' => [
                'coaching_booking_id' => (string) $booking->id,
                'user_id' => (string) $user->id,
            ],
        ]);

        return CoachingPayment::create([
            'coaching_booking_id' => $booking->id,
            'user_id' => $user->id,
            'stripe_checkout_session_id' => $session->id,
            'amount_chf' => $booking->amount_chf,
            'currency' => strtoupper($currency),
            'status' => 'pending',
            'checkout_url' => $session->url,
        ]);
    }
}
