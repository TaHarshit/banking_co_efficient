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
        foreach (['users', 'businesses', 'bank_managers'] as $tableName) {
            Schema::table($tableName, function (Blueprint $table) {
                $table->text('mfa_secret')->nullable();
                $table->timestamp('mfa_enabled_at')->nullable();
            });
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        foreach (['users', 'businesses', 'bank_managers'] as $tableName) {
            Schema::table($tableName, function (Blueprint $table) {
                $table->dropColumn(['mfa_secret', 'mfa_enabled_at']);
            });
        }
    }
};
