<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table): void {
            $table->string('username', 50)->nullable()->after('name');
            $table->boolean('is_primary')->default(false)->after('store_id');
        });

        $used = [];
        DB::table('users')->orderBy('id')->get(['id', 'email'])->each(function (object $user) use (&$used): void {
            $localPart = Str::before((string) $user->email, '@');
            $base = Str::slug($localPart, '_');
            $base = trim(substr($base !== '' ? $base : 'user', 0, 40), '_');
            $candidate = $base;
            $suffix = 1;

            while (isset($used[strtolower($candidate)])) {
                $candidate = substr($base, 0, 40).((string) ++$suffix);
            }

            $used[strtolower($candidate)] = true;
            DB::table('users')->where('id', $user->id)->update(['username' => $candidate]);
        });

        Schema::table('users', function (Blueprint $table): void {
            $table->string('username', 50)->nullable(false)->change();
            $table->unique('username', 'uq_users_username');
            $table->unsignedBigInteger('primary_merchant_store_id')->nullable()
                ->virtualAs("CASE WHEN `role` = 'merchant' AND `is_primary` = 1 AND `deleted_at` IS NULL THEN `store_id` ELSE NULL END");
            $table->unique('primary_merchant_store_id', 'uq_users_primary_merchant_store');
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table): void {
            $table->dropUnique('uq_users_primary_merchant_store');
            $table->dropUnique('uq_users_username');
            $table->dropColumn(['primary_merchant_store_id', 'is_primary', 'username']);
        });
    }
};
