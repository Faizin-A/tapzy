<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('merchant_activation_codes', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('store_id')->constrained()->cascadeOnDelete();
            $table->foreignId('nfc_card_id')->constrained()->cascadeOnDelete();
            $table->foreignId('merchant_user_id')->constrained('users')->cascadeOnDelete();
            $table->char('code_digest', 64)->unique();
            $table->enum('status', ['active', 'used', 'revoked'])->default('active');
            $table->timestamp('issued_at');
            $table->timestamp('expires_at');
            $table->timestamp('used_at')->nullable();
            $table->timestamp('revoked_at')->nullable();
            $table->foreignId('issued_by_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['merchant_user_id', 'status'], 'idx_merchant_activation_user_status');
            $table->index(['status', 'expires_at'], 'idx_merchant_activation_status_expiry');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('merchant_activation_codes');
    }
};
