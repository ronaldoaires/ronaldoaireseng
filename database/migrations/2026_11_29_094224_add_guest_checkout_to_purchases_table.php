<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

/**
 * Guest checkout: each purchase gets a public, unguessable order code, keeps
 * the payer data typed at checkout and the Pix QR Code shown on the site.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('purchases', function (Blueprint $table) {
            $table->uuid('uuid')->nullable()->unique()->after('id');
            $table->text('payer_cpf')->nullable()->after('licensed_name');
            $table->string('payer_phone', 20)->nullable()->after('payer_cpf');
            $table->text('pix_qr_code')->nullable()->after('payment_method');
            $table->mediumText('pix_qr_image')->nullable()->after('pix_qr_code');
            $table->timestamp('pix_expires_at')->nullable()->after('pix_qr_image');
        });

        // Existing orders also need a code, so their order page works.
        DB::table('purchases')->whereNull('uuid')->orderBy('id')->lazyById()->each(function (object $purchase) {
            DB::table('purchases')->where('id', $purchase->id)->update(['uuid' => (string) Str::uuid()]);
        });
    }

    public function down(): void
    {
        Schema::table('purchases', function (Blueprint $table) {
            $table->dropUnique(['uuid']);
            $table->dropColumn(['uuid', 'payer_cpf', 'payer_phone', 'pix_qr_code', 'pix_qr_image', 'pix_expires_at']);
        });
    }
};
