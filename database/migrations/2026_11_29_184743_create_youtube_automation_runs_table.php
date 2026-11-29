<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // One row per YouTube comment that matched an automation: the reply history.
        Schema::create('youtube_automation_runs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('youtube_automation_id')->constrained()->cascadeOnDelete();
            $table->string('status', 20)->comment('App\Enums\YoutubeRunStatus');

            // The same comment shows up on every check, so its id is the idempotency key.
            $table->string('comment_id', 100)->unique();
            $table->string('video_id', 20);
            $table->string('author_channel_id', 64);
            $table->string('author_name')->nullable();
            $table->text('comment_text');

            $table->string('link_token', 16)->nullable()->unique()->comment('Public code of the tracked link');
            $table->text('reply_text')->nullable();
            $table->string('reply_id', 120)->nullable();
            $table->timestamp('replied_at')->nullable();
            $table->timestamp('clicked_at')->nullable();
            $table->text('error')->nullable();
            $table->timestamps();

            // "Never answer the same person twice on the same video".
            $table->index(['video_id', 'author_channel_id', 'status'], 'yt_runs_video_author_status_index');
            $table->index(['youtube_automation_id', 'created_at'], 'yt_runs_automation_created_at_index');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('youtube_automation_runs');
    }
};
