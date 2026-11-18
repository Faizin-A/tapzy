<?php

namespace Tests\Feature;

use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class UserPrimaryMerchantMigrationTest extends TestCase
{
    private string $connectionName = 'primary_migration_test';
    private string $previousDefault;

    protected function setUp(): void
    {
        parent::setUp();

        $this->previousDefault = (string) config('database.default');
        $sqlite = config('database.connections.sqlite');
        self::assertSame('sqlite', $sqlite['driver'] ?? null, 'Migration test requires the configured SQLite connection.');
        self::assertSame(':memory:', $sqlite['database'] ?? null, 'Migration test must use an in-memory database.');

        config([
            "database.connections.{$this->connectionName}" => $sqlite,
            'database.default' => $this->connectionName,
        ]);
        DB::purge($this->connectionName);

        Schema::create('users', function ($table): void {
            $table->id();
            $table->string('name', 150);
            $table->string('email')->unique();
            $table->string('password');
            $table->string('role', 30);
            $table->unsignedBigInteger('store_id')->nullable();
            $table->unsignedInteger('session_generation')->default(1);
            $table->softDeletes();
            $table->timestamps();
        });

        DB::table('users')->insert([
            ['id' => 1, 'name' => 'Legacy Admin', 'email' => 'admin@example.test', 'password' => 'unchanged-admin-hash', 'role' => 'super_admin', 'store_id' => null, 'session_generation' => 4, 'deleted_at' => null],
            ['id' => 2, 'name' => 'Legacy Merchant A', 'email' => 'same@example.test', 'password' => 'unchanged-merchant-a-hash', 'role' => 'merchant', 'store_id' => 10, 'session_generation' => 7, 'deleted_at' => null],
            ['id' => 3, 'name' => 'Legacy Merchant B', 'email' => 'same@another.test', 'password' => 'unchanged-merchant-b-hash', 'role' => 'merchant', 'store_id' => 10, 'session_generation' => 9, 'deleted_at' => null],
            ['id' => 4, 'name' => 'Archived Merchant', 'email' => 'archived@example.test', 'password' => 'unchanged-archived-hash', 'role' => 'merchant', 'store_id' => 20, 'session_generation' => 3, 'deleted_at' => '2026-01-01 00:00:00'],
            ['id' => 5, 'name' => 'Legacy Merchant C', 'email' => 'merchant-c@example.test', 'password' => 'unchanged-merchant-c-hash', 'role' => 'merchant', 'store_id' => 20, 'session_generation' => 5, 'deleted_at' => null],
        ]);
    }

    protected function tearDown(): void
    {
        config(['database.default' => $this->previousDefault]);
        DB::purge($this->connectionName);
        config(["database.connections.{$this->connectionName}" => null]);

        parent::tearDown();
    }

    public function test_migration_leaves_all_existing_accounts_non_primary_and_preserves_identity_fields(): void
    {
        $migration = require database_path('migrations/2026_11_15_000000_add_username_and_primary_merchant_to_users_table.php');
        $migration->up();

        self::assertSame(0, DB::table('users')->where('is_primary', true)->count());
        self::assertSame(5, DB::table('users')->where('is_primary', false)->count());
        self::assertSame(5, DB::table('users')->whereNotNull('username')->pluck('username')->unique()->count());
        self::assertSame(5, DB::table('users')->whereNull('primary_merchant_store_id')->count());

        self::assertDatabaseHas('users', [
            'id' => 1,
            'email' => 'admin@example.test',
            'password' => 'unchanged-admin-hash',
            'role' => 'super_admin',
            'store_id' => null,
            'session_generation' => 4,
            'is_primary' => false,
        ], $this->connectionName);
        self::assertDatabaseHas('users', [
            'id' => 2,
            'email' => 'same@example.test',
            'password' => 'unchanged-merchant-a-hash',
            'role' => 'merchant',
            'store_id' => 10,
            'session_generation' => 7,
            'is_primary' => false,
        ], $this->connectionName);
    }

    public function test_generated_unique_key_allows_manual_primary_for_only_one_merchant_per_store(): void
    {
        $migration = require database_path('migrations/2026_11_15_000000_add_username_and_primary_merchant_to_users_table.php');
        $migration->up();

        DB::table('users')->where('id', 2)->update(['is_primary' => true]);
        self::assertSame(10, (int) DB::table('users')->where('id', 2)->value('primary_merchant_store_id'));

        try {
            DB::table('users')->where('id', 3)->update(['is_primary' => true]);
            self::fail('The unique generated key must reject a second active primary merchant for the same store.');
        } catch (QueryException) {
            self::assertSame(1, DB::table('users')->where('store_id', 10)->where('is_primary', true)->count());
        }

        DB::table('users')->where('id', 5)->update(['is_primary' => true]);
        self::assertSame(20, (int) DB::table('users')->where('id', 5)->value('primary_merchant_store_id'));
    }
}
