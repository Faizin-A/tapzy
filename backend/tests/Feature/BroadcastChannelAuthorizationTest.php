<?php

namespace Tests\Feature;

use App\Models\Store;
use App\Models\User;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Tests\Support\InteractsWithPrefixedMySqlDatabase;
use Tests\TestCase;
use Throwable;

class BroadcastChannelAuthorizationTest extends TestCase
{
    use InteractsWithPrefixedMySqlDatabase;

    private array $migrations = [];

    protected function setUp(): void
    {
        parent::setUp();

        config([
            'app.key' => 'base64:YWFhYWFhYWFhYWFhYWFhYWFhYWFhYWFhYWFhYWFhYWE=',
            'broadcasting.default' => 'pusher',
            'broadcasting.connections.pusher.key' => 'tapzy-test-key',
            'broadcasting.connections.pusher.secret' => 'tapzy-test-secret',
            'broadcasting.connections.pusher.app_id' => 'tapzy-test-app',
            'session.driver' => 'array',
            'sanctum.stateful' => ['localhost:3000'],
        ]);

        require base_path('routes/channels.php');

        $this->setUpPrefixedMySqlDatabase('bca');

        foreach ([
            '0001_01_01_000000_create_users_table.php',
            '2026_11_06_000000_create_stores_table.php',
        ] as $path) {
            $migration = require database_path('migrations/'.$path);
            $migration->up();
            $this->migrations[] = $migration;
        }

        $this->addTenantColumnsWithPrefixedForeignKey();
        $this->addSessionGeneration();
        $this->addStoreExpiry();
    }

    protected function tearDown(): void
    {
        foreach (array_reverse($this->migrations) as $migration) {
            try {
                $migration->down();
            } catch (Throwable) {
                // The prefixed connection is discarded below.
            }
        }

        $this->tearDownPrefixedMySqlDatabase([
            'users', 'stores', 'sessions', 'password_reset_tokens',
        ]);

        parent::tearDown();
    }

    public function test_active_merchant_can_authorize_own_store_queue_channel(): void
    {
        [$store, $merchant] = $this->merchantFixture('own-channel');

        $this->merchantRequest($merchant)
            ->postJson('/broadcasting/auth', [
                'socket_id' => '1234.5678',
                'channel_name' => 'private-stores.'.$store->id.'.queues',
            ])
            ->assertOk()
            ->assertJsonStructure(['auth']);
    }

    public function test_merchant_cannot_authorize_another_store_queue_channel(): void
    {
        [$storeA, $merchantA] = $this->merchantFixture('channel-a');
        [$storeB] = $this->merchantFixture('channel-b');

        $this->merchantRequest($merchantA)
            ->postJson('/broadcasting/auth', [
                'socket_id' => '1234.5678',
                'channel_name' => 'private-stores.'.$storeB->id.'.queues',
            ])
            ->assertForbidden();
    }

    public function test_non_merchant_cannot_authorize_merchant_queue_channel(): void
    {
        [$store] = $this->merchantFixture('role-channel');
        $adminId = DB::table('users')->insertGetId([
            'name' => 'Super Admin',
            'email' => 'admin-'.Str::lower(Str::random(8)).'@example.test',
            'password' => 'irrelevant',
            'role' => 'super_admin',
            'store_id' => null,
            'session_generation' => 1,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $admin = User::query()->findOrFail($adminId);

        $this->merchantRequest($admin)
            ->postJson('/broadcasting/auth', [
                'socket_id' => '1234.5678',
                'channel_name' => 'private-stores.'.$store->id.'.queues',
            ])
            ->assertForbidden();
    }

    public function test_inactive_store_cannot_authorize_queue_channel_while_past_store_expires_at_remains_allowed(): void
    {
        [$inactiveStore, $inactiveMerchant] = $this->merchantFixture('inactive-channel');
        $inactiveStore->update(['is_active' => false]);

        $this->merchantRequest($inactiveMerchant)
            ->postJson('/broadcasting/auth', [
                'socket_id' => '1234.5678',
                'channel_name' => 'private-stores.'.$inactiveStore->id.'.queues',
            ])
            ->assertForbidden();

        [$expiredStore, $expiredMerchant] = $this->merchantFixture('expired-channel');
        $expiredStore->update(['expires_at' => now()->subMinute()]);

        $this->merchantRequest($expiredMerchant)
            ->postJson('/broadcasting/auth', [
                'socket_id' => '1234.5678',
                'channel_name' => 'private-stores.'.$expiredStore->id.'.queues',
            ])
            ->assertOk()
            ->assertJsonStructure(['auth']);
    }

    public function test_soft_deleted_merchant_cannot_authorize_queue_channel(): void
    {
        [$store, $merchant] = $this->merchantFixture('deleted-channel');
        $merchant->delete();

        $this->merchantRequest($merchant)
            ->postJson('/broadcasting/auth', [
                'socket_id' => '1234.5678',
                'channel_name' => 'private-stores.'.$store->id.'.queues',
            ])
            ->assertUnauthorized();
    }

    public function test_customer_public_channel_does_not_use_broadcast_auth_endpoint(): void
    {
        $this->postJson('/broadcasting/auth', [
            'socket_id' => '1234.5678',
            'channel_name' => 'public-stores.public-token.queue-updates',
        ])->assertUnauthorized();
    }

    private function merchantRequest(User $user): static
    {
        Auth::forgetGuards();

        return $this->withHeaders([
            'Origin' => 'http://localhost:3000',
            'Referer' => 'http://localhost:3000/',
        ])->withSession([
            'auth_session_generation' => 1,
        ])->actingAs($user, 'web');
    }

    /** @return array{0: Store, 1: User} */
    private function merchantFixture(string $suffix): array
    {
        $store = Store::query()->create([
            'name' => 'Store '.$suffix,
            'slug' => 'store-'.$suffix.'-'.Str::lower(Str::random(6)),
            'is_active' => true,
            'expires_at' => now()->addYear(),
        ]);

        $id = DB::table('users')->insertGetId([
            'name' => 'Merchant',
            'email' => $suffix.'-'.Str::lower(Str::random(8)).'@example.test',
            'password' => 'irrelevant',
            'role' => 'merchant',
            'store_id' => $store->id,
            'session_generation' => 1,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return [$store, User::query()->findOrFail($id)];
    }

    private function addTenantColumnsWithPrefixedForeignKey(): void
    {
        Schema::table('users', function (Blueprint $table): void {
            $table->enum('role', ['super_admin', 'merchant'])->default('merchant');
            $table->unsignedBigInteger('store_id')->nullable();
            $table->softDeletes();
            $table->index('role', 'bca_users_role_idx');
            $table->index('store_id', 'bca_users_store_idx');
            $table->index('deleted_at', 'bca_users_deleted_idx');
            $table->foreign('store_id', 'bca_users_store_fk')
                ->references('id')->on('stores')
                ->restrictOnDelete()->cascadeOnUpdate();
        });
    }

    private function addSessionGeneration(): void
    {
        Schema::table('users', function (Blueprint $table): void {
            $table->unsignedBigInteger('session_generation')->default(1);
        });
    }

    private function addStoreExpiry(): void
    {
        Schema::table('stores', function (Blueprint $table): void {
            $table->timestamp('expires_at')->nullable()->index();
        });
    }
}
