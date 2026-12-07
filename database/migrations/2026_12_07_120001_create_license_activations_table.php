<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Computers a license key is active on. A released row frees its seat and
 * comes back to life if the same computer activates again.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('license_activations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('purchase_id')->constrained()->cascadeOnDelete();
            $table->char('machine_hash', 64);          // SHA-256 of the hardware ids, made by the workbook
            $table->string('machine_name', 100)->nullable(); // Windows computer name, shown to the buyer
            $table->string('app_version', 20)->nullable();
            $table->timestamp('activated_at');
            $table->timestamp('last_seen_at');
            $table->timestamp('released_at')->nullable();
            $table->timestamps();
            $table->unique(['purchase_id', 'machine_hash']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('license_activations');
    }
};
