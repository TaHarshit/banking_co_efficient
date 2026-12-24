<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('in_app_auth_tokens')) {
            Schema::create('in_app_auth_tokens', function (Blueprint $table) {
                $table->id();
                $table->string('identifier', 50)->unique();
                $table->text('access_token')->nullable();
                $table->text('refresh_token')->nullable();
                $table->dateTime('token_expiry_time')->nullable();
                $table->timestamps();
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('in_app_auth_tokens');
    }
};

