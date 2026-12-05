<?php

namespace Tests\Feature\Admin;

use App\Models\Store;
use App\Models\StoreSubscription;
use App\Models\User;
use App\Services\Audit\AuditLogService;
use App\Services\Store\StoreManagementService;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Mockery;
use Tests\TestCase;

class StoreProvisioningTest extends TestCase
{
    use RefreshDatabase;

    public function test_store_creation_allocates_code_and_pending_primary_merchant(): void
    {
        $actor = User::factory()->superAdmin()->create();

        $store = app(StoreManagementService::class)->create([
            'name' => 'Toko Pertama',
            'expires_at' => now()->addYear(),
        ], $actor);

        $merchant = $store->users()->where('is_primary', true)->firstOrFail();

        $this->assertSame('TAPZY-001', $store->store_code);
        $this->assertSame('admin', $merchant->username);
        $this->assertTrue($merchant->isPendingActivation());
        $this->assertTrue($merchant->getAuthPassword() !== '');
        $this->assertSame(1, $store->users()->where('is_primary', true)->count());
        $this->assertSame(0, $store->nfcCards()->count());
        $this->assertSame(0, StoreSubscription::query()->where('store_id', $store->id)->count());
    }

    public function test_username_admin_is_scoped_to_each_store(): void
    {
        $actor = User::factory()->superAdmin()->create();
        $service = app(StoreManagementService::class);

        $first = $service->create(['name' => 'Toko Pertama', 'expires_at' => now()->addYear()], $actor);
        $second = $service->create(['name' => 'Toko Kedua', 'expires_at' => now()->addYear()], $actor);

        $this->assertSame('admin', $first->users()->value('username'));
        $this->assertSame('admin', $second->users()->value('username'));
        $this->assertSame('TAPZY-002', $second->store_code);
        $this->assertSame(2, User::query()->where('username', 'admin')->count());
        $this->assertSame(2, Store::query()->count());
        $this->assertSame(2, User::query()->where('role', 'merchant')->where('activation_status', 'pending_activation')->count());
    }

    public function test_super_admin_can_create_store_through_api(): void
    {
        $actor = User::factory()->superAdmin()->create();
        config(['app.timezone' => 'Asia/Jakarta']);
        $selectedExpiry = CarbonImmutable::parse('2027-04-12 14:35:00', 'Asia/Jakarta');

        $response = $this->withHeaders([
            'Origin' => 'http://localhost:3000',
            'Referer' => 'http://localhost:3000/',
        ])->withSession(['auth_session_generation' => 1])
            ->actingAs($actor, 'web')
            ->postJson('/api/v1/admin/stores', [
                'name' => 'Toko API',
                'expires_at' => $selectedExpiry->toIso8601String(),
            ]);

        $response->assertCreated()
            ->assertJsonPath('data.store_code', 'TAPZY-001')
            ->assertJsonPath('data.name', 'Toko API')
            ->assertJsonPath('data.subscription', null)
            ->assertJsonPath('data.primary_merchant_activation_status', 'pending_activation');

        $store = Store::query()->where('name', 'Toko API')->firstOrFail();
        $this->assertTrue($store->expires_at->equalTo($selectedExpiry));
        $this->assertSame($selectedExpiry->utc()->format('Y-m-d H:i:s'), DB::table('stores')->where('id', $store->id)->value('expires_at'));
        $this->assertSame(1, $store->users()->where('is_primary', true)->count());
        $this->assertSame('pending_activation', $store->users()->where('is_primary', true)->value('activation_status'));
        $this->assertSame(0, $store->nfcCards()->count());
    }

    public function test_store_creation_requires_a_super_admin_selected_future_expiry(): void
    {
        config(['app.timezone' => 'Asia/Jakarta']);
        $admin = User::factory()->superAdmin()->create();
        $headers = ['Origin' => 'http://localhost:3000', 'Referer' => 'http://localhost:3000/'];

        $this->withHeaders($headers)->withSession(['auth_session_generation' => 1])
            ->actingAs($admin, 'web')
            ->postJson('/api/v1/admin/stores', ['name' => 'Tanpa Expiry'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('expires_at');

        $this->withHeaders($headers)->withSession(['auth_session_generation' => 1])
            ->actingAs($admin, 'web')
            ->postJson('/api/v1/admin/stores', [
                'name' => 'Expiry Lampau',
                'expires_at' => now()->subDay()->toIso8601String(),
            ])->assertUnprocessable()->assertJsonValidationErrors('expires_at');

        $this->withHeaders($headers)->withSession(['auth_session_generation' => 1])
            ->actingAs($admin, 'web')
            ->postJson('/api/v1/admin/stores', [
                'name' => 'Expiry Hari Ini',
                'expires_at' => now()->startOfDay()->toDateString(),
            ])->assertUnprocessable()->assertJsonValidationErrors('expires_at');

        $this->assertDatabaseMissing('stores', ['name' => 'Tanpa Expiry']);
        $this->assertDatabaseMissing('stores', ['name' => 'Expiry Lampau']);
        $this->assertDatabaseMissing('stores', ['name' => 'Expiry Hari Ini']);
    }

    public function test_merchant_cannot_create_store_or_select_store_expiry(): void
    {
        $store = Store::query()->create([
            'store_code' => 'TAPZY-MERCHANT',
            'name' => 'Merchant own store',
            'slug' => 'merchant-own-store',
            'is_active' => true,
            'expires_at' => now()->addYear(),
        ]);
        $merchant = User::factory()->merchant($store)->create();

        $this->withHeaders(['Origin' => 'http://localhost:3000', 'Referer' => 'http://localhost:3000/'])
            ->withSession(['auth_session_generation' => $merchant->session_generation])
            ->actingAs($merchant, 'web')
            ->postJson('/api/v1/admin/stores', [
                'name' => 'Unauthorized Store',
                'expires_at' => now()->addYear()->toIso8601String(),
            ])->assertUnauthorized();

        $this->assertDatabaseMissing('stores', ['name' => 'Unauthorized Store']);
    }

    public function test_provisioning_rolls_back_store_and_merchant_when_audit_fails(): void
    {
        $actor = User::factory()->superAdmin()->create();
        $audit = Mockery::mock(AuditLogService::class);
        $audit->shouldReceive('storeSnapshot')->once()->andReturn([]);
        $audit->shouldReceive('record')->once()->andThrow(new \RuntimeException('audit failure'));
        $this->app->instance(AuditLogService::class, $audit);

        try {
            app(StoreManagementService::class)->create([
                'name' => 'Toko Gagal',
                'expires_at' => now()->addYear(),
            ], $actor);
            $this->fail('Provisioning must fail when the audit write cannot complete.');
        } catch (\RuntimeException) {
            $this->assertSame(0, Store::query()->where('name', 'Toko Gagal')->count());
            $this->assertSame(0, User::query()->where('role', 'merchant')->count());
            $this->assertSame(0, StoreSubscription::query()->count());
        }
    }
}
