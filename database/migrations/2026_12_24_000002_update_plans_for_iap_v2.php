<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('plans', function (Blueprint $table) {
            if (! Schema::hasColumn('plans', 'plan_slug')) {
                $table->string('plan_slug', 50)->nullable()->unique()->after('name');
            }
            if (! Schema::hasColumn('plans', 'currency')) {
                $table->string('currency', 3)->default('CHF')->after('price');
            }
            if (! Schema::hasColumn('plans', 'analyses_quota')) {
                $table->unsignedInteger('analyses_quota')->nullable()->after('validity_type');
            }
            if (! Schema::hasColumn('plans', 'questions_quota')) {
                $table->unsignedInteger('questions_quota')->nullable()->after('analyses_quota');
            }
            if (! Schema::hasColumn('plans', 'is_recharge')) {
                $table->boolean('is_recharge')->default(false)->after('questions_quota');
            }
        });
    }

    public function down(): void
    {
        Schema::table('plans', function (Blueprint $table) {
            $columns = array_filter(
                ['plan_slug', 'currency', 'analyses_quota', 'questions_quota', 'is_recharge'],
                fn (string $col) => Schema::hasColumn('plans', $col)
            );
            if (! empty($columns)) {
                $table->dropColumn($columns);
            }
        });
    }
};

