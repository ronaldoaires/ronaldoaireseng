<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('instagram_automations', function (Blueprint $table) {
            // Links pasted in automated DMs are not clickable, so the link goes in a button.
            $table->string('link_button_label', 20)->nullable()->after('link_url');
        });
    }

    public function down(): void
    {
        Schema::table('instagram_automations', function (Blueprint $table) {
            $table->dropColumn('link_button_label');
        });
    }
};
