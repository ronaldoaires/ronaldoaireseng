<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * A guest purchase can exist without an account (the buyer may never give an
 * e-mail). Its order link delivers the files a limited number of times, and
 * those downloads are logged against the purchase instead of a user.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('purchases', function (Blueprint $table) {
            $table->foreignId('user_id')->nullable()->change();
            $table->unsignedSmallInteger('download_count')->default(0)->after('paid_at');
        });

        Schema::table('product_downloads', function (Blueprint $table) {
            $table->foreignId('user_id')->nullable()->change();
            $table->foreignId('purchase_id')->nullable()->after('user_id')->constrained()->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('product_downloads', function (Blueprint $table) {
            $table->dropConstrainedForeignId('purchase_id');
        });

        Schema::table('purchases', function (Blueprint $table) {
            $table->dropColumn('download_count');
        });
    }
};
