<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        if (DB::getDriverName() === 'sqlite' && Schema::hasColumn('users', 'status')) {
            Schema::table('users', function (Blueprint $table): void {
                $table->string('status', 32)->default('active')->change();
            });
        }

        Schema::table('users', function (Blueprint $table): void {
            if (! Schema::hasColumn('users', 'privacy_policy_accepted_at')) {
                $table->timestamp('privacy_policy_accepted_at')->nullable()->after('ai_profile_consent_version');
            }
            if (! Schema::hasColumn('users', 'privacy_policy_version')) {
                $table->string('privacy_policy_version', 32)->nullable()->after('privacy_policy_accepted_at');
            }
        });

        if (Schema::hasTable('coaching_bookings') && Schema::hasColumn('coaching_bookings', 'user_id')) {
            Schema::table('coaching_bookings', function (Blueprint $table): void {
                $table->dropForeign(['user_id']);
                $table->unsignedBigInteger('user_id')->nullable()->change();
                $table->foreign('user_id')->references('id')->on('users')->nullOnDelete();
            });
        }

        if (Schema::hasTable('coaching_payments') && Schema::hasColumn('coaching_payments', 'user_id')) {
            Schema::table('coaching_payments', function (Blueprint $table): void {
                $table->dropForeign(['user_id']);
                $table->unsignedBigInteger('user_id')->nullable()->change();
                $table->foreign('user_id')->references('id')->on('users')->nullOnDelete();
            });
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('users', function (Blueprint $table): void {
            $cols = array_filter([
                Schema::hasColumn('users', 'privacy_policy_accepted_at') ? 'privacy_policy_accepted_at' : null,
                Schema::hasColumn('users', 'privacy_policy_version') ? 'privacy_policy_version' : null,
            ]);
            if (! empty($cols)) {
                $table->dropColumn($cols);
            }
        });

        if (Schema::hasTable('coaching_payments') && Schema::hasColumn('coaching_payments', 'user_id')) {
            Schema::table('coaching_payments', function (Blueprint $table): void {
                $table->dropForeign(['user_id']);
                $table->unsignedBigInteger('user_id')->nullable(false)->change();
                $table->foreign('user_id')->references('id')->on('users')->cascadeOnDelete();
            });
        }

        if (Schema::hasTable('coaching_bookings') && Schema::hasColumn('coaching_bookings', 'user_id')) {
            Schema::table('coaching_bookings', function (Blueprint $table): void {
                $table->dropForeign(['user_id']);
                $table->unsignedBigInteger('user_id')->nullable(false)->change();
                $table->foreign('user_id')->references('id')->on('users')->cascadeOnDelete();
            });
        }
    }
};
