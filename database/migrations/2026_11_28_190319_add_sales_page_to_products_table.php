<?php

use Database\Seeders\Support\SalesPageContent;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Adds the admin-managed long sales page and moves the copy that used to
     * live in config/showcase.php (ebook_sales) into the existing ebook.
     */
    public function up(): void
    {
        Schema::table('products', function (Blueprint $table) {
            $table->json('sales_page')->nullable()->after('sales_reasons');
        });

        $hasConcreteEbook = DB::table('products')
            ->where('slug', SalesPageContent::CONCRETE_EBOOK_SLUG)
            ->whereNull('sales_page')
            ->exists();

        if ($hasConcreteEbook) {
            DB::table('products')
                ->where('slug', SalesPageContent::CONCRETE_EBOOK_SLUG)
                ->update(['sales_page' => json_encode(SalesPageContent::concreteEbook(), JSON_UNESCAPED_UNICODE)]);
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('products', function (Blueprint $table) {
            $table->dropColumn('sales_page');
        });
    }
};
