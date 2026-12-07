<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Version and date of the license terms accepted in the workbook, kept with each trial and activation.
 */
return new class extends Migration
{
    public function up(): void
    {
        foreach (['license_activations', 'license_trials'] as $name) {
            Schema::table($name, function (Blueprint $table) {
                $table->string('terms_version', 20)->nullable()->after('app_version');
                $table->timestamp('terms_accepted_at')->nullable()->after('terms_version');
            });
        }
    }

    public function down(): void
    {
        foreach (['license_activations', 'license_trials'] as $name) {
            Schema::table($name, function (Blueprint $table) {
                $table->dropColumn(['terms_version', 'terms_accepted_at']);
            });
        }
    }
};
