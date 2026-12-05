<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table): void {
            $table->string('activation_status', 32)->default('active')->after('role');
            $table->timestamp('activated_at')->nullable()->after('activation_status');
            $table->timestamp('activation_expires_at')->nullable()->after('activated_at');
        });

        Schema::table('users', function (Blueprint $table): void {
            $table->string('email')->nullable()->change();
        });

        Schema::create('nfc_card_inventory', function (Blueprint $table): void {
            $table->id();
            $table->string('uid', 255)->unique();
            $table->string('raw_uid', 255)->nullable();
            $table->string('technology', 64)->nullable();
            $table->string('card_type', 64)->nullable();
            $table->enum('status', ['available', 'allocated', 'retired', 'quarantined'])->default('available');
            $table->foreignId('allocated_to_store_id')->nullable()->constrained('stores')->nullOnDelete();
            $table->timestamp('allocated_at')->nullable();
            $table->timestamp('retired_at')->nullable();
            $table->text('notes')->nullable();
            $table->timestamps();
            $table->index(['status', 'id']);
        });

        Schema::table('nfc_cards', function (Blueprint $table): void {
            $table->foreignId('inventory_id')->nullable()->after('store_id')->constrained('nfc_card_inventory')->restrictOnDelete();
            $table->unique('inventory_id', 'uq_nfc_cards_inventory_id');
        });
    }

    public function down(): void
    {
        Schema::table('nfc_cards', function (Blueprint $table): void {
            $table->dropUnique('uq_nfc_cards_inventory_id');
            $table->dropConstrainedForeignId('inventory_id');
        });
        Schema::dropIfExists('nfc_card_inventory');
        Schema::table('users', function (Blueprint $table): void {
            $table->dropColumn(['activation_status', 'activated_at', 'activation_expires_at']);
            $table->string('email')->nullable(false)->change();
        });
    }
};
