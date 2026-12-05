<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('store_subscriptions', function (Blueprint $table): void {
            $table->dropUnique('store_subscriptions_is_current_unique');
            $table->unique(['store_id', 'is_current'], 'uq_store_subscriptions_current');
        });
    }

    public function down(): void
    {
        Schema::table('store_subscriptions', function (Blueprint $table): void {
            $table->dropUnique('uq_store_subscriptions_current');
            $table->unique('is_current', 'store_subscriptions_is_current_unique');
        });
    }
};
