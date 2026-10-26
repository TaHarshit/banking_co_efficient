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
        Schema::table('skill_assessment_exams', function (Blueprint $table) {
            if (!Schema::hasColumn('skill_assessment_exams', 'standard_score')) {
                $table->decimal('standard_score', 8, 2)->nullable()->default(0)->after('percentage');
                $table->decimal('standard_max_score', 8, 2)->nullable()->default(0)->after('standard_score');
                $table->decimal('standard_percentage', 5, 2)->nullable()->default(0)->after('standard_max_score');
                $table->decimal('bank_score', 8, 2)->nullable()->default(null)->after('standard_percentage');
                $table->decimal('bank_max_score', 8, 2)->nullable()->default(null)->after('bank_score');
                $table->decimal('bank_percentage', 5, 2)->nullable()->default(null)->after('bank_max_score');
            }
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('skill_assessment_exams', function (Blueprint $table) {
            $table->dropColumn([
                'standard_score',
                'standard_max_score',
                'standard_percentage',
                'bank_score',
                'bank_max_score',
                'bank_percentage',
            ]);
        });
    }
};
