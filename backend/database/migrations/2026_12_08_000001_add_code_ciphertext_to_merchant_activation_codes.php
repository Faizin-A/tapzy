<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('merchant_activation_codes', function (Blueprint $table): void {
            $table->text('code_ciphertext')->nullable()->after('code_digest');
        });
    }

    public function down(): void
    {
        Schema::table('merchant_activation_codes', function (Blueprint $table): void {
            $table->dropColumn('code_ciphertext');
        });
    }
};
