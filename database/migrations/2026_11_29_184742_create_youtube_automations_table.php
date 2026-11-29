<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // "Comment a keyword, get a reply with the link" rules for the owner's YouTube channel.
        Schema::create('youtube_automations', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->boolean('is_active')->default(true);

            $table->string('video_id', 20);
            $table->string('video_title', 255)->nullable()->comment('Snapshot shown in the admin');
            $table->string('video_thumbnail_url', 1000)->nullable();

            $table->json('keywords')->comment('Words or phrases that trigger the rule');
            $table->string('match_type', 20)->default('contains')->comment('App\Enums\YoutubeMatchType');

            $table->string('link_url', 1000)->nullable()->comment('Destination; sent through the click-tracking route');
            $table->json('replies')->comment('Reply variations, one picked at random each time');

            // Comments older than this are never answered, so turning a rule on does not flood old comments.
            $table->timestamp('replies_since')->nullable();
            $table->unsignedInteger('click_count')->default(0);
            $table->timestamps();

            $table->index(['is_active', 'video_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('youtube_automations');
    }
};
