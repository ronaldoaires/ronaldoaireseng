<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** Starting set of thank-you variations, editable in the admin. */
    private const THANKS = [
        '{usuario}, muito obrigado! 🙏',
        'Valeu demais, {usuario}! 👊',
        'Obrigado pelo apoio, {usuario}! 👷',
        '{usuario}, fico feliz que gostou! 😄',
        'Tamo junto, {usuario}! 💪',
        'Obrigado, {usuario}! Tem mais conteúdo vindo aí 🏗️',
        '{usuario}, valeu pelo comentário! 🙌',
        'Agradeço de coração, {usuario}! 💙',
    ];

    public function up(): void
    {
        // Posts and videos that received comments (snapshot shown in the inbox).
        Schema::create('comment_media', function (Blueprint $table) {
            $table->id();
            $table->string('platform', 20)->comment('App\Enums\CommentPlatform');
            $table->string('external_id', 40);
            $table->string('title', 500)->nullable();
            $table->string('thumbnail_url', 1000)->nullable();
            $table->string('permalink', 500)->nullable();
            $table->unsignedInteger('comments_count')->nullable()->comment('Platform total at the last full read; a new value triggers another read');
            $table->timestamps();

            $table->unique(['platform', 'external_id']);
        });

        // One row per conversation: a top-level comment and everything under it.
        Schema::create('comment_threads', function (Blueprint $table) {
            $table->id();
            $table->foreignId('comment_media_id')->constrained('comment_media')->cascadeOnDelete();
            $table->string('platform', 20)->comment('App\Enums\CommentPlatform');
            $table->string('external_id', 100)->comment('Id of the top-level comment, which every reply is sent to');
            $table->unsignedInteger('reply_count')->default(0)->comment('Platform total at the last read');
            $table->string('status', 20)->default('pending')->comment('App\Enums\CommentThreadStatus');

            // Copy of the newest message, so the list needs no extra query.
            $table->string('last_message_id', 100)->nullable();
            $table->string('last_message_author')->nullable();
            $table->text('last_message_text')->nullable();
            $table->boolean('last_message_is_own')->default(false);
            $table->timestamp('last_message_at')->nullable();

            $table->boolean('is_praise')->default(false)->comment('Newest message only needs a thank-you');
            $table->string('closed_message_id', 100)->nullable()->comment('Newest message when closed by hand; a newer one reopens the thread');
            $table->timestamps();

            $table->unique(['platform', 'external_id']);
            $table->index(['platform', 'status', 'last_message_at']);
        });

        Schema::create('comment_messages', function (Blueprint $table) {
            $table->id();
            $table->foreignId('comment_thread_id')->constrained()->cascadeOnDelete();
            $table->string('external_id', 100);
            $table->string('author_name')->nullable();
            $table->boolean('is_own')->default(false);
            $table->text('text');
            $table->timestamp('published_at')->nullable();
            $table->timestamps();

            $table->unique(['comment_thread_id', 'external_id']);
        });

        // Texts reused in the inbox: ready answers and thank-you variations.
        Schema::create('saved_replies', function (Blueprint $table) {
            $table->id();
            $table->string('kind', 20)->comment('App\Enums\SavedReplyKind');
            $table->string('title', 80)->nullable();
            $table->text('text');
            $table->unsignedInteger('sort_order')->default(0);
            $table->timestamps();
        });

        DB::table('saved_replies')->insert(array_map(fn (string $text, int $index) => [
            'kind' => 'thanks',
            'title' => null,
            'text' => $text,
            'sort_order' => $index + 1,
            'created_at' => now(),
            'updated_at' => now(),
        ], self::THANKS, array_keys(self::THANKS)));
    }

    public function down(): void
    {
        Schema::dropIfExists('saved_replies');
        Schema::dropIfExists('comment_messages');
        Schema::dropIfExists('comment_threads');
        Schema::dropIfExists('comment_media');
    }
};
