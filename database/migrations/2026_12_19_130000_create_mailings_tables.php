<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * E-mail notices sent from the panel: to the buyers of the chosen products,
 * or to every customer when no product is chosen.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('mailings', function (Blueprint $table) {
            $table->id();
            $table->string('subject', 150);
            $table->longText('body');
            $table->string('button_label', 60)->nullable();
            $table->string('button_url', 500)->nullable();
            $table->boolean('is_essential')->default(false)->comment('Notice about a bought product: also goes to buyers who left the news list');
            $table->boolean('include_trials')->default(false)->comment('Also goes to who started a free trial of the chosen products');
            $table->timestamp('dispatched_at')->nullable();
            $table->timestamp('paused_at')->nullable();
            $table->timestamp('completed_at')->nullable();
            $table->string('last_error')->nullable()->comment('Why the last batch stopped, e.g. mail server offline');
            $table->timestamps();
        });

        // No rows for a mailing = every customer.
        Schema::create('mailing_product', function (Blueprint $table) {
            $table->foreignId('mailing_id')->constrained()->cascadeOnDelete();
            $table->foreignId('product_id')->constrained()->cascadeOnDelete();
            $table->primary(['mailing_id', 'product_id']);
        });

        Schema::create('mailing_deliveries', function (Blueprint $table) {
            $table->id();
            $table->foreignId('mailing_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('email')->nullable()->comment('Erased when the account is closed');
            $table->string('name')->nullable();
            $table->string('origin', 20)->comment('App\\Enums\\MailingOrigin');
            $table->char('token', 40)->unique()->comment('Public code of the unsubscribe link');
            $table->string('status', 20)->default('pending')->comment('App\\Enums\\MailingDeliveryStatus');
            $table->unsignedTinyInteger('attempts')->default(0);
            $table->timestamp('attempted_at')->nullable()->index();
            $table->timestamp('finished_at')->nullable();
            $table->string('detail')->nullable();
            $table->timestamps();
            $table->unique(['mailing_id', 'email']);
            $table->index(['status', 'mailing_id']);
        });

        // Only a hash: enough to never write again, without keeping the address.
        Schema::create('mailing_optouts', function (Blueprint $table) {
            $table->id();
            $table->char('email_hash', 64)->unique();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('mailing_optouts');
        Schema::dropIfExists('mailing_deliveries');
        Schema::dropIfExists('mailing_product');
        Schema::dropIfExists('mailings');
    }
};
