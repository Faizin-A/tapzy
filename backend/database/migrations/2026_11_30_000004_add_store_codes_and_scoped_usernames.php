<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('stores', function (Blueprint $table): void {
            $table->string('store_code', 20)->nullable()->after('id');
        });

        $nextCode = 1;
        DB::table('stores')->orderBy('id')->get(['id'])->each(function (object $store) use (&$nextCode): void {
            DB::table('stores')->where('id', $store->id)->update([
                'store_code' => sprintf('TAPZY-%03d', $nextCode++),
            ]);
        });

        Schema::table('stores', function (Blueprint $table): void {
            $table->string('store_code', 20)->nullable(false)->change();
            $table->unique('store_code', 'uq_stores_store_code');
        });

        Schema::create('store_code_sequences', function (Blueprint $table): void {
            $table->unsignedTinyInteger('id')->primary();
            $table->unsignedBigInteger('next_code');
        });

        DB::table('store_code_sequences')->insert([
            'id' => 1,
            'next_code' => $nextCode,
        ]);

        Schema::table('users', function (Blueprint $table): void {
            $table->dropUnique('uq_users_username');
            $table->unique(['store_id', 'username'], 'uq_users_store_username');
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table): void {
            $table->dropUnique('uq_users_store_username');
            $table->unique('username', 'uq_users_username');
        });

        Schema::dropIfExists('store_code_sequences');

        Schema::table('stores', function (Blueprint $table): void {
            $table->dropUnique('uq_stores_store_code');
            $table->dropColumn('store_code');
        });
    }
};
