<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('youtube_automations', function (Blueprint $table) {
            // Links in Shorts comments are not clickable, so a short, typeable path is offered instead.
            $table->string('link_slug', 40)->nullable()->unique()->after('link_url');
            $table->string('link_hint', 150)->nullable()->after('link_slug')->comment('Text placed right after the short link');
        });
    }

    public function down(): void
    {
        Schema::table('youtube_automations', function (Blueprint $table) {
            $table->dropUnique(['link_slug']);
            $table->dropColumn(['link_slug', 'link_hint']);
        });
    }
};
