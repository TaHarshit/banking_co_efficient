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
        Schema::create('coaching_topics', function (Blueprint $table) {
            $table->id();
            $table->string('title');
            $table->decimal('default_price_chf', 10, 2)->nullable();
            $table->boolean('is_active')->default(true);
            $table->unsignedInteger('sort_order')->default(0);
            $table->timestamps();
        });

        Schema::create('coaching_sessions', function (Blueprint $table) {
            $table->id();
            $table->string('title');
            $table->text('description')->nullable();
            $table->string('type', 32)->default('one_to_one'); // one_to_one, group, seminar
            $table->foreignId('coach_id')->constrained('coaches')->cascadeOnDelete();
            $table->boolean('is_paid')->default(false);
            $table->decimal('price_chf', 10, 2)->default(0);
            $table->string('currency', 3)->default('CHF');
            $table->unsignedInteger('capacity')->default(1);
            $table->dateTime('starts_at');
            $table->unsignedSmallInteger('duration_minutes')->default(60);
            $table->string('repeat_rule', 32)->default('once'); // once, bi_monthly, quarterly
            $table->string('visibility_rule', 32)->default('all_members'); // all_members, below_score_3_5
            $table->decimal('max_assessment_score', 4, 2)->nullable();
            $table->dateTime('show_in_app_from')->nullable();
            $table->dateTime('registration_closes_at')->nullable();
            $table->string('meeting_url', 512)->nullable();
            $table->unsignedSmallInteger('meeting_url_release_hours')->default(24);
            $table->string('status', 32)->default('draft'); // draft, published, full, cancelled, completed
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['coach_id', 'starts_at']);
            $table->index(['status', 'starts_at']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('coaching_sessions');
        Schema::dropIfExists('coaching_topics');
    }
};

