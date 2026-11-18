<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('nfc_cards', function (Blueprint $table): void {
            // Existing tokens are intentionally not backfilled: only their hashes remain.
            $table->text('public_token_encrypted')->nullable()->after('public_token_hash');
        });
    }

    public function down(): void
    {
        Schema::table('nfc_cards', function (Blueprint $table): void {
            $table->dropColumn('public_token_encrypted');
        });
    }
};
