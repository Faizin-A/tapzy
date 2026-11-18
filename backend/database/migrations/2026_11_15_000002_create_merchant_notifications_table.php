<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('merchant_notifications', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('store_id')->constrained('stores')->restrictOnDelete()->cascadeOnUpdate();
            $table->foreignId('recipient_user_id')->constrained('users')->restrictOnDelete()->cascadeOnUpdate();
            $table->foreignId('sender_user_id')->nullable()->constrained('users')->nullOnDelete()->cascadeOnUpdate();
            $table->string('type', 80);
            $table->string('title', 180);
            $table->text('body');
            $table->json('data')->nullable();
            $table->dateTime('expires_at_snapshot')->nullable();
            $table->unsignedSmallInteger('warning_days')->nullable();
            $table->char('dedupe_key', 64)->unique();
            $table->timestamp('sent_at')->useCurrent();
            $table->timestamp('read_at')->nullable();
            $table->timestamps();
            $table->index(['recipient_user_id', 'read_at', 'sent_at'], 'idx_merchant_notifications_inbox');
            $table->index(['store_id', 'sent_at'], 'idx_merchant_notifications_history');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('merchant_notifications');
    }
};
