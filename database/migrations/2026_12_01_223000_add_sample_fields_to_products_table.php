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
        Schema::table('products', function (Blueprint $table) {
            // Text of the shareable free-sample page (/ebooks/{slug}/amostra-gratis).
            $table->text('sample_text')->nullable()->after('preview_images');
            $table->unsignedInteger('sample_downloads')->default(0)->after('sample_text');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('products', function (Blueprint $table) {
            $table->dropColumn(['sample_text', 'sample_downloads']);
        });
    }
};
