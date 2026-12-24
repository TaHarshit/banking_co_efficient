<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('user_subscriptions', function (Blueprint $table) {
            if (! Schema::hasColumn('user_subscriptions', 'transaction_id')) {
                $table->string('transaction_id', 191)->nullable()->unique()->after('purchase_token');
            }
            if (! Schema::hasColumn('user_subscriptions', 'original_transaction_id')) {
                $table->string('original_transaction_id', 191)->nullable()->index()->after('transaction_id');
            }
            if (! Schema::hasColumn('user_subscriptions', 'environment')) {
                $table->string('environment', 20)->default('production')->after('purchase_from');
            }
            if (! Schema::hasColumn('user_subscriptions', 'raw_response')) {
                $table->longText('raw_response')->nullable()->after('notes');
            }
            if (! Schema::hasColumn('user_subscriptions', 'analyses_quota')) {
                $table->unsignedInteger('analyses_quota')->default(0)->after('user_quota');
            }
            if (! Schema::hasColumn('user_subscriptions', 'analyses_used')) {
                $table->unsignedInteger('analyses_used')->default(0)->after('analyses_quota');
            }
            if (! Schema::hasColumn('user_subscriptions', 'questions_quota')) {
                $table->unsignedInteger('questions_quota')->default(0)->after('analyses_used');
            }
            if (! Schema::hasColumn('user_subscriptions', 'questions_used')) {
                $table->unsignedInteger('questions_used')->default(0)->after('questions_quota');
            }
            if (! Schema::hasColumn('user_subscriptions', 'recharge_analyses_total')) {
                $table->unsignedInteger('recharge_analyses_total')->default(0)->after('questions_used');
            }
            if (! Schema::hasColumn('user_subscriptions', 'recharge_analyses_used')) {
                $table->unsignedInteger('recharge_analyses_used')->default(0)->after('recharge_analyses_total');
            }
            if (! Schema::hasColumn('user_subscriptions', 'recharge_questions_total')) {
                $table->unsignedInteger('recharge_questions_total')->default(0)->after('recharge_analyses_used');
            }
            if (! Schema::hasColumn('user_subscriptions', 'recharge_questions_used')) {
                $table->unsignedInteger('recharge_questions_used')->default(0)->after('recharge_questions_total');
            }
            if (! Schema::hasColumn('user_subscriptions', 'parent_subscription_id')) {
                $table->foreignId('parent_subscription_id')
                    ->nullable()
                    ->after('plan_id')
                    ->constrained('user_subscriptions')
                    ->nullOnDelete();
            }
        });
    }

    public function down(): void
    {
        Schema::table('user_subscriptions', function (Blueprint $table) {
            if (Schema::hasColumn('user_subscriptions', 'parent_subscription_id')) {
                $table->dropForeign(['parent_subscription_id']);
            }
            $columns = array_filter([
                'transaction_id',
                'original_transaction_id',
                'environment',
                'raw_response',
                'analyses_quota',
                'analyses_used',
                'questions_quota',
                'questions_used',
                'recharge_analyses_total',
                'recharge_analyses_used',
                'recharge_questions_total',
                'recharge_questions_used',
                'parent_subscription_id',
            ], fn (string $col) => Schema::hasColumn('user_subscriptions', $col));

            if (! empty($columns)) {
                $table->dropColumn($columns);
            }
        });
    }
};

