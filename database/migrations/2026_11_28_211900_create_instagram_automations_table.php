<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // "Comment a keyword, get a DM" rules for the owner's Instagram account.
        Schema::create('instagram_automations', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->boolean('is_active')->default(true);

            // Null media_id means the rule watches every post of the account.
            $table->string('media_id', 40)->nullable();
            $table->string('media_caption', 500)->nullable()->comment('Snapshot shown in the admin');
            $table->string('media_thumbnail_url', 1000)->nullable();
            $table->string('media_permalink', 500)->nullable();

            $table->json('keywords')->comment('Lowercase words or phrases that trigger the rule');
            $table->string('match_type', 20)->default('contains')->comment('App\Enums\InstagramMatchType');

            $table->text('dm_message');
            $table->string('link_url', 1000)->nullable()->comment('Destination; sent through the click-tracking route');

            $table->boolean('reply_publicly')->default(false);
            $table->json('public_replies')->nullable()->comment('Variations picked at random for the public reply');

            $table->unsignedInteger('click_count')->default(0);
            $table->timestamps();

            $table->index(['is_active', 'media_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('instagram_automations');
    }
};
