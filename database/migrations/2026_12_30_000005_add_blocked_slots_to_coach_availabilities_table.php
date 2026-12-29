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
        Schema::table('coach_availabilities', function (Blueprint $table) {
            $table->json('blocked_slots')->nullable()->after('custom_end_time');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('coach_availabilities', function (Blueprint $table) {
            $table->dropColumn('blocked_slots');
        });
    }
};

