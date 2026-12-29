<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('launch_usage_counters', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('user_id')->comment('0 = global daily counter, >0 = per-user counter');
            $table->date('usage_date')->nullable()->comment('NULL = lifetime launch total, YYYY-MM-DD = daily counter');
            $table->unsignedInteger('analyses_used')->default(0);
            $table->unsignedInteger('questions_used')->default(0);
            $table->timestamps();

            $table->unique(['user_id', 'usage_date'], 'launch_usage_user_date_unique');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('launch_usage_counters');
    }
};

