<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('sections', function (Blueprint $table) {
            if (! Schema::hasColumn('sections', 'requires_consent')) {
                $table->boolean('requires_consent')->default(false)->after('is_active');
            }
        });

        // Rename existing "Your psychological profile" / "Votre profil psychologique" sections
        DB::table('sections')
            ->where(function ($q) {
                $q->whereRaw('LOWER(title_en) LIKE ?', ['%psychological profile%'])
                    ->orWhereRaw('LOWER(title_fr) LIKE ?', ['%profil psychologique%']);
            })
            ->update([
                'title_en' => 'Your negotiation style',
                'title_fr' => 'Votre style de négociation',
                'requires_consent' => true,
            ]);

        Schema::table('users', function (Blueprint $table) {
            if (! Schema::hasColumn('users', 'ai_profile_consent')) {
                $table->boolean('ai_profile_consent')->nullable()->after('status');
            }
            if (! Schema::hasColumn('users', 'ai_profile_consented_at')) {
                $table->timestamp('ai_profile_consented_at')->nullable()->after('ai_profile_consent');
            }
            if (! Schema::hasColumn('users', 'ai_profile_consent_withdrawn_at')) {
                $table->timestamp('ai_profile_consent_withdrawn_at')->nullable()->after('ai_profile_consented_at');
            }
            if (! Schema::hasColumn('users', 'ai_profile_consent_version')) {
                $table->string('ai_profile_consent_version', 32)->nullable()->after('ai_profile_consent_withdrawn_at');
            }
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $cols = array_filter([
                Schema::hasColumn('users', 'ai_profile_consent') ? 'ai_profile_consent' : null,
                Schema::hasColumn('users', 'ai_profile_consented_at') ? 'ai_profile_consented_at' : null,
                Schema::hasColumn('users', 'ai_profile_consent_withdrawn_at') ? 'ai_profile_consent_withdrawn_at' : null,
                Schema::hasColumn('users', 'ai_profile_consent_version') ? 'ai_profile_consent_version' : null,
            ]);
            if (! empty($cols)) {
                $table->dropColumn($cols);
            }
        });

        Schema::table('sections', function (Blueprint $table) {
            if (Schema::hasColumn('sections', 'requires_consent')) {
                $table->dropColumn('requires_consent');
            }
        });
    }
};

