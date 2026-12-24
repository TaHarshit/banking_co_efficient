<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('businesses', function (Blueprint $table) {
            if (! Schema::hasColumn('businesses', 'is_pilot')) {
                $table->boolean('is_pilot')->default(false)->after('user_quota');
            }
            if (! Schema::hasColumn('businesses', 'analyses_quota')) {
                $table->unsignedInteger('analyses_quota')->default(0)->after('is_pilot');
            }
            if (! Schema::hasColumn('businesses', 'analyses_used')) {
                $table->unsignedInteger('analyses_used')->default(0)->after('analyses_quota');
            }
            if (! Schema::hasColumn('businesses', 'questions_quota')) {
                $table->unsignedInteger('questions_quota')->default(0)->after('analyses_used');
            }
            if (! Schema::hasColumn('businesses', 'questions_used')) {
                $table->unsignedInteger('questions_used')->default(0)->after('questions_quota');
            }
            if (! Schema::hasColumn('businesses', 'recharge_analyses_total')) {
                $table->unsignedInteger('recharge_analyses_total')->default(0)->after('questions_used');
            }
            if (! Schema::hasColumn('businesses', 'recharge_analyses_used')) {
                $table->unsignedInteger('recharge_analyses_used')->default(0)->after('recharge_analyses_total');
            }
            if (! Schema::hasColumn('businesses', 'recharge_questions_total')) {
                $table->unsignedInteger('recharge_questions_total')->default(0)->after('recharge_analyses_used');
            }
            if (! Schema::hasColumn('businesses', 'recharge_questions_used')) {
                $table->unsignedInteger('recharge_questions_used')->default(0)->after('recharge_questions_total');
            }
        });

        Schema::table('ai_jobs', function (Blueprint $table) {
            if (! Schema::hasColumn('ai_jobs', 'quota_source')) {
                $table->string('quota_source', 30)->nullable()->after('attempts');
            }
            if (! Schema::hasColumn('ai_jobs', 'quota_subscription_id')) {
                $table->foreignId('quota_subscription_id')
                    ->nullable()
                    ->after('quota_source')
                    ->constrained('user_subscriptions')
                    ->nullOnDelete();
            }
            if (! Schema::hasColumn('ai_jobs', 'quota_business_id')) {
                $table->foreignId('quota_business_id')
                    ->nullable()
                    ->after('quota_subscription_id')
                    ->constrained('businesses')
                    ->nullOnDelete();
            }
            if (! Schema::hasColumn('ai_jobs', 'quota_refunded_at')) {
                $table->timestamp('quota_refunded_at')->nullable()->after('quota_business_id');
            }
        });
    }

    public function down(): void
    {
        Schema::table('ai_jobs', function (Blueprint $table) {
            if (Schema::hasColumn('ai_jobs', 'quota_subscription_id')) {
                $table->dropForeign(['quota_subscription_id']);
            }
            if (Schema::hasColumn('ai_jobs', 'quota_business_id')) {
                $table->dropForeign(['quota_business_id']);
            }
            $columns = array_filter([
                'quota_source',
                'quota_subscription_id',
                'quota_business_id',
                'quota_refunded_at',
            ], fn (string $col) => Schema::hasColumn('ai_jobs', $col));

            if (! empty($columns)) {
                $table->dropColumn($columns);
            }
        });

        Schema::table('businesses', function (Blueprint $table) {
            $columns = array_filter([
                'is_pilot',
                'analyses_quota',
                'analyses_used',
                'questions_quota',
                'questions_used',
                'recharge_analyses_total',
                'recharge_analyses_used',
                'recharge_questions_total',
                'recharge_questions_used',
            ], fn (string $col) => Schema::hasColumn('businesses', $col));

            if (! empty($columns)) {
                $table->dropColumn($columns);
            }
        });
    }
};

