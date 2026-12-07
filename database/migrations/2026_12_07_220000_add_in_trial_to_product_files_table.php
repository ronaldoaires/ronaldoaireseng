<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Files of a spreadsheet that the free-trial page also hands out (the tutorials that teach how to use it).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('product_files', function (Blueprint $table) {
            $table->boolean('in_trial')->default(false)->after('sort_order');
        });
    }

    public function down(): void
    {
        Schema::table('product_files', function (Blueprint $table) {
            $table->dropColumn('in_trial');
        });
    }
};
