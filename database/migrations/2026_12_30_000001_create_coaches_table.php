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
        Schema::create('coaches', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('name');
            $table->string('email')->nullable();
            $table->string('title')->nullable();
            $table->string('timezone', 64)->default('Europe/Zurich');
            $table->string('working_hours_start', 5)->default('10:00');
            $table->string('working_hours_end', 5)->default('17:00');
            $table->unsignedSmallInteger('slot_duration_minutes')->default(45);
            $table->unsignedSmallInteger('buffer_minutes')->default(15);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('coaches');
    }
};

