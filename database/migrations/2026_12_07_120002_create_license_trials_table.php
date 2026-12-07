<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Free trials of a spreadsheet: one per product and computer, whatever the
 * e-mail. The end date is set by the server, so the computer clock does not count.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('license_trials', function (Blueprint $table) {
            $table->id();
            $table->foreignId('product_id')->constrained()->cascadeOnDelete();
            $table->char('machine_hash', 64);
            $table->string('machine_name', 100)->nullable();
            $table->string('email');
            $table->string('app_version', 20)->nullable();
            $table->timestamp('started_at');
            $table->timestamp('expires_at');
            $table->timestamp('last_seen_at');
            $table->timestamps();
            $table->unique(['product_id', 'machine_hash']);
            $table->index('email');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('license_trials');
    }
};
