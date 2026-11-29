<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // One row per comment that matched an automation: the dispatch history.
        Schema::create('instagram_automation_runs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('instagram_automation_id')->constrained()->cascadeOnDelete();
            $table->string('status', 20)->comment('App\Enums\InstagramRunStatus');

            // Meta retries webhooks, so the comment id is the idempotency key.
            $table->string('comment_id', 40)->unique();
            $table->string('media_id', 40);
            $table->string('commenter_id', 40);
            $table->string('commenter_username')->nullable();
            $table->text('comment_text');

            $table->string('link_token', 16)->nullable()->unique()->comment('Public code of the tracked link');
            $table->timestamp('dm_sent_at')->nullable();
            $table->timestamp('public_reply_sent_at')->nullable();
            $table->timestamp('clicked_at')->nullable();
            $table->text('error')->nullable();
            $table->timestamps();

            // "Never message the same person twice on the same post".
            $table->index(['media_id', 'commenter_id', 'status'], 'ig_runs_media_commenter_status_index');
            $table->index(['instagram_automation_id', 'created_at'], 'ig_runs_automation_created_at_index');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('instagram_automation_runs');
    }
};
