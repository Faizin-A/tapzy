<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('platform_orders', function (Blueprint $table): void {
            $table->id();
            $table->string('order_number', 40)->unique();
            $table->enum('status', ['created', 'payment_pending', 'payment_verified', 'provisioning', 'partially_failed', 'partially_cancelled', 'fulfillment_ready', 'fulfillment_started', 'completed', 'cancelled'])->default('created');
            $table->enum('payment_status', ['unpaid', 'partially_paid', 'paid', 'rejected'])->default('unpaid');
            $table->enum('provisioning_status', ['pending', 'in_progress', 'completed', 'partially_failed', 'blocked_inventory'])->default('pending');
            $table->foreignId('created_by_user_id')->constrained('users')->restrictOnDelete();
            $table->string('recipient_name', 150)->nullable();
            $table->string('recipient_phone', 40)->nullable();
            $table->string('recipient_email')->nullable();
            $table->text('shipping_address')->nullable();
            $table->timestamps();
            $table->index(['status', 'created_at']);
        });

        Schema::create('platform_order_items', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('platform_order_id')->constrained()->cascadeOnDelete();
            $table->unsignedInteger('quantity')->default(1);
            $table->string('description', 255)->nullable();
            $table->enum('status', ['pending', 'provisioning', 'provisioned', 'failed', 'blocked_inventory', 'cancelled'])->default('pending');
            $table->string('idempotency_key', 128)->unique();
            $table->foreignId('store_id')->nullable()->constrained('stores')->restrictOnDelete();
            $table->foreignId('merchant_user_id')->nullable()->constrained('users')->restrictOnDelete();
            $table->foreignId('nfc_card_id')->nullable()->constrained('nfc_cards')->restrictOnDelete();
            $table->text('failure_reason')->nullable();
            $table->text('cancellation_reason')->nullable();
            $table->timestamp('provisioned_at')->nullable();
            $table->timestamp('cancelled_at')->nullable();
            $table->timestamps();
            $table->index(['platform_order_id', 'status']);
        });

        Schema::create('platform_order_payments', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('platform_order_id')->constrained()->cascadeOnDelete();
            $table->decimal('amount', 15, 2);
            $table->char('currency', 3)->default('IDR');
            $table->string('method', 64)->nullable();
            $table->string('reference', 150)->nullable();
            $table->enum('status', ['pending', 'submitted', 'verified', 'rejected', 'corrected'])->default('pending');
            $table->foreignId('verified_by_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('verified_at')->nullable();
            $table->text('rejection_reason')->nullable();
            $table->foreignId('corrected_payment_id')->nullable()->constrained('platform_order_payments')->nullOnDelete();
            $table->timestamps();
            $table->index(['platform_order_id', 'status']);
        });

        Schema::create('platform_order_effective_payments', function (Blueprint $table): void {
            $table->foreignId('platform_order_id')->primary()->constrained()->cascadeOnDelete();
            $table->foreignId('payment_id')->unique()->constrained('platform_order_payments')->restrictOnDelete();
            $table->foreignId('set_by_user_id')->constrained('users')->restrictOnDelete();
            $table->timestamps();
        });

        Schema::create('platform_provisioning_attempts', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('platform_order_item_id')->constrained()->cascadeOnDelete();
            $table->unsignedInteger('attempt_number');
            $table->enum('status', ['started', 'succeeded', 'failed', 'blocked_inventory']);
            $table->string('idempotency_key', 128);
            $table->string('error_code', 80)->nullable();
            $table->text('error_message')->nullable();
            $table->string('source', 32)->default('queue');
            $table->timestamps();
            $table->unique(['platform_order_item_id', 'attempt_number'], 'uq_provision_attempt_item_no');
            $table->unique(['platform_order_item_id', 'idempotency_key'], 'uq_provision_attempt_item_key');
        });

        Schema::create('activation_codes', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('platform_order_item_id')->constrained()->cascadeOnDelete();
            $table->char('digest', 64)->unique();
            $table->enum('status', ['active', 'used', 'expired', 'revoked', 'superseded'])->default('active');
            $table->timestamp('issued_at');
            $table->timestamp('expires_at');
            $table->timestamp('used_at')->nullable();
            $table->timestamp('revoked_at')->nullable();
            $table->string('reason', 255)->nullable();
            $table->timestamps();
            $table->index(['platform_order_item_id', 'status']);
        });

        Schema::create('platform_order_item_current_codes', function (Blueprint $table): void {
            $table->foreignId('platform_order_item_id')->primary()->constrained()->cascadeOnDelete();
            $table->foreignId('activation_code_id')->unique()->constrained('activation_codes')->restrictOnDelete();
            $table->timestamps();
        });

        Schema::create('fulfillment_artifacts', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('platform_order_id')->constrained()->cascadeOnDelete();
            $table->foreignId('platform_order_item_id')->nullable()->constrained()->nullOnDelete();
            $table->unsignedInteger('version')->default(1);
            $table->unsignedInteger('attempt')->default(1);
            $table->string('storage_disk', 64);
            $table->string('storage_path', 500);
            $table->char('checksum', 64)->nullable();
            $table->string('encryption_key_id', 128)->nullable();
            $table->enum('status', ['pending', 'ready', 'expired', 'superseded', 'revoked', 'failed'])->default('pending');
            $table->string('idempotency_key', 128)->unique();
            $table->timestamp('expires_at')->nullable();
            $table->timestamp('superseded_at')->nullable();
            $table->timestamp('revoked_at')->nullable();
            $table->timestamps();
            $table->index(['platform_order_id', 'status']);
        });

        Schema::create('shipments', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('platform_order_id')->unique()->constrained()->restrictOnDelete();
            $table->enum('status', ['ready', 'processing', 'shipped', 'delivered', 'cancelled'])->default('ready');
            $table->string('carrier', 80)->nullable();
            $table->string('tracking_number', 150)->nullable()->unique();
            $table->timestamp('shipped_at')->nullable();
            $table->timestamp('delivered_at')->nullable();
            $table->foreignId('created_by_user_id')->constrained('users')->restrictOnDelete();
            $table->timestamps();
        });

        Schema::create('shipment_items', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('shipment_id')->constrained()->cascadeOnDelete();
            $table->foreignId('platform_order_item_id')->unique()->constrained()->restrictOnDelete();
            $table->timestamps();
        });

        Schema::create('merchant_recovery_requests', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('user_id')->constrained()->restrictOnDelete();
            $table->char('token_digest', 64)->unique();
            $table->enum('status', ['pending', 'approved', 'rejected', 'used', 'expired'])->default('pending');
            $table->timestamp('issued_at');
            $table->timestamp('expires_at');
            $table->timestamp('used_at')->nullable();
            $table->foreignId('approved_by_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->text('rejection_reason')->nullable();
            $table->timestamps();
            $table->index(['user_id', 'status']);
        });

        Schema::create('nfc_card_replacements', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('old_card_id')->constrained('nfc_cards')->restrictOnDelete();
            $table->foreignId('replacement_card_id')->constrained('nfc_cards')->restrictOnDelete();
            $table->string('reason', 255);
            $table->decimal('fee', 15, 2)->nullable();
            $table->string('payment_status', 32)->nullable();
            $table->foreignId('created_by_user_id')->constrained('users')->restrictOnDelete();
            $table->timestamps();
            $table->unique('old_card_id');
            $table->unique('replacement_card_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('nfc_card_replacements');
        Schema::dropIfExists('merchant_recovery_requests');
        Schema::dropIfExists('shipment_items');
        Schema::dropIfExists('shipments');
        Schema::dropIfExists('fulfillment_artifacts');
        Schema::dropIfExists('platform_order_item_current_codes');
        Schema::dropIfExists('activation_codes');
        Schema::dropIfExists('platform_provisioning_attempts');
        Schema::dropIfExists('platform_order_effective_payments');
        Schema::dropIfExists('platform_order_payments');
        Schema::dropIfExists('platform_order_items');
        Schema::dropIfExists('platform_orders');
    }
};
