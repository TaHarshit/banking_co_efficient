<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('coaching_requests', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('topic_id')->nullable()->constrained('coaching_topics')->nullOnDelete();
            $table->string('topic_title');
            $table->string('format', 32)->default('one_to_one'); // one_to_one, group
            $table->json('preferred_slots')->nullable();
            $table->text('notes')->nullable();
            $table->foreignId('coach_id')->nullable()->constrained('coaches')->nullOnDelete();
            $table->dateTime('proposed_starts_at')->nullable();
            $table->unsignedSmallInteger('duration_minutes')->default(45);
            $table->boolean('is_paid')->default(true);
            $table->decimal('price_chf', 10, 2)->default(150);
            $table->string('status', 32)->default('new'); // new, slot_offered, accepted_by_member, payment_pending, confirmed, no_fit, declined, cancelled
            $table->text('admin_notes')->nullable();
            $table->dateTime('responded_at')->nullable();
            $table->timestamps();

            $table->index(['status', 'created_at']);
        });

        Schema::create('coaching_bookings', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('coaching_session_id')->nullable()->constrained('coaching_sessions')->cascadeOnDelete();
            $table->foreignId('coaching_request_id')->nullable()->constrained('coaching_requests')->cascadeOnDelete();
            $table->foreignId('coach_id')->constrained('coaches')->cascadeOnDelete();
            $table->dateTime('starts_at');
            $table->dateTime('ends_at');
            $table->unsignedInteger('seat_count')->default(1);
            $table->decimal('amount_chf', 10, 2)->default(0);
            $table->string('payment_status', 32)->default('free'); // free, pending, paid, expired, refunded
            $table->string('booking_status', 32)->default('confirmed'); // held, confirmed, waitlisted, cancelled, expired
            $table->dateTime('hold_expires_at')->nullable();
            $table->dateTime('reminder_3d_sent_at')->nullable();
            $table->dateTime('reminder_24h_sent_at')->nullable();
            $table->dateTime('reminder_1h_sent_at')->nullable();
            $table->timestamps();

            $table->index(['coach_id', 'starts_at', 'booking_status']);
            $table->index(['booking_status', 'hold_expires_at']);
        });

        Schema::create('coaching_payments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('coaching_booking_id')->constrained('coaching_bookings')->cascadeOnDelete();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->string('stripe_checkout_session_id')->unique();
            $table->string('stripe_payment_intent_id')->nullable();
            $table->decimal('amount_chf', 10, 2);
            $table->string('currency', 3)->default('CHF');
            $table->string('status', 32)->default('pending'); // pending, paid, expired, failed, refunded
            $table->text('checkout_url')->nullable();
            $table->dateTime('paid_at')->nullable();
            $table->json('raw_payload')->nullable();
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('coaching_payments');
        Schema::dropIfExists('coaching_bookings');
        Schema::dropIfExists('coaching_requests');
    }
};

