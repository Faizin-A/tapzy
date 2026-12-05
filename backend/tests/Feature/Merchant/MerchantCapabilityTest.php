<?php

namespace Tests\Feature\Merchant;

use App\Models\Store;
use App\Models\StoreSubscription;
use App\Models\User;
use App\Services\Store\StoreManagementService;
use App\Services\Subscription\SubscriptionService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Tests\TestCase;

class MerchantCapabilityTest extends TestCase
{
    use RefreshDatabase;

    public function test_merchant_with_valid_trial_can_open_session_and_create_queue(): void
    {
        [$store, $merchant] = $this->merchantFixture('valid-trial');

        $this->merchantRequest($merchant)->getJson('/api/v1/merchant/dashboard')->assertOk();
        $this->merchantRequest($merchant)->postJson('/api/v1/merchant/queue-session')->assertOk();
        $this->merchantRequest($merchant)
            ->withHeader('Idempotency-Key', '00000000-0000-4000-8000-000000000011')
            ->postJson('/api/v1/merchant/queues/manual', ['customer_name' => 'Pelanggan Trial'])
            ->assertCreated();

        $subscription = StoreSubscription::query()->where('store_id', $store->id)->firstOrFail();
        $this->assertSame('trialing', $subscription->status);
        $this->assertTrue($subscription->isActive());
    }

    public function test_expired_subscription_is_blocked(): void
    {
        [$store, $merchant] = $this->merchantFixture('expired');
        StoreSubscription::query()->where('store_id', $store->id)->update([
            'status' => 'expired',
            'current_period_end' => now()->subDay(),
        ]);

        $this->merchantRequest($merchant)->getJson('/api/v1/merchant/queues')->assertForbidden();
    }

    public function test_cancelled_subscription_is_active_only_until_non_null_period_end(): void
    {
        [$store, $merchant] = $this->merchantFixture('cancelled-period');
        $subscription = StoreSubscription::query()->where('store_id', $store->id)->firstOrFail();
        $subscription->status = 'cancelled';
        $subscription->current_period_end = now()->addDay();
        $subscription->save();

        $this->assertTrue($subscription->fresh()->isActive());
        $this->merchantRequest($merchant)->getJson('/api/v1/merchant/queues')->assertOk();

        $subscription->current_period_end = now()->subSecond();
        $subscription->save();
        $this->assertFalse($subscription->fresh()->isActive());
        $this->merchantRequest($merchant)->getJson('/api/v1/merchant/queues')->assertForbidden();

        $subscription->current_period_end = null;
        $subscription->save();
        $this->assertFalse($subscription->fresh()->isActive());
        $this->merchantRequest($merchant)->getJson('/api/v1/merchant/queues')->assertForbidden();
    }

    public function test_suspended_subscription_is_blocked(): void
    {
        [$store, $merchant] = $this->merchantFixture('suspended');
        StoreSubscription::query()->where('store_id', $store->id)->update([
            'status' => 'suspended',
            'current_period_end' => now()->subDay(),
            'suspended_at' => now(),
        ]);

        $this->merchantRequest($merchant)->getJson('/api/v1/merchant/queues')->assertForbidden();
    }

    public function test_inactive_store_is_blocked(): void
    {
        [$store, $merchant] = $this->merchantFixture('inactive');
        $store->update(['is_active' => false]);
        $this->merchantRequest($merchant)->getJson('/api/v1/merchant/queues')->assertForbidden();
    }

    public function test_expired_store_with_valid_subscription_is_allowed_by_subscription_policy(): void
    {
        [$store, $merchant] = $this->merchantFixture('expired-store');
        $store->update(['expires_at' => now()->subDay()]);

        $this->assertTrue(StoreSubscription::query()->where('store_id', $store->id)->firstOrFail()->isActive());
        $this->merchantRequest($merchant)->getJson('/api/v1/merchant/queues')->assertOk();
    }

    public function test_subscription_lifecycle_does_not_change_store_expiry_or_manual_active_status(): void
    {
        [$store] = $this->merchantFixture('separated-lifecycle');
        $admin = User::factory()->superAdmin()->create();
        $subscription = StoreSubscription::query()->where('store_id', $store->id)->firstOrFail();
        $originalExpiry = $store->fresh()->expires_at;
        $service = app(SubscriptionService::class);

        $suspended = $service->suspend($subscription, 'Test suspension', $admin);
        $this->assertTrue($store->fresh()->is_active);
        $this->assertEquals($originalExpiry, $store->fresh()->expires_at);
        $this->assertFalse($service->canOperate($store->fresh()));

        $store->is_active = false;
        $store->save();
        $service->reactivate($suspended, $admin);

        $this->assertFalse($store->fresh()->is_active);
        $this->assertEquals($originalExpiry, $store->fresh()->expires_at);
        $this->assertFalse($service->canOperate($store->fresh()));

        $store->is_active = true;
        $store->save();
        $store->is_active = false;
        $store->save();
        $service->extend($suspended->fresh(), 10, $admin);
        $this->assertFalse($store->fresh()->is_active);
        $this->assertEquals($originalExpiry, $store->fresh()->expires_at);
    }

    public function test_other_tenant_subscription_cannot_grant_access(): void
    {

        [$storeA, $merchantA] = $this->merchantFixture('tenant-a');
        [$storeB] = $this->merchantFixture('tenant-b');
        StoreSubscription::query()->where('store_id', $storeA->id)->update([
            'status' => 'suspended',
            'current_period_end' => now()->subDay(),
        ]);

        $this->assertTrue(StoreSubscription::query()->where('store_id', $storeB->id)->firstOrFail()->isActive());
        $this->merchantRequest($merchantA)->getJson('/api/v1/merchant/queues')->assertForbidden();
    }

    /** @return array{0: Store, 1: User} */
    private function merchantFixture(string $suffix): array
    {
        $admin = User::factory()->superAdmin()->create();
        $store = app(StoreManagementService::class)->create([
            'name' => 'Store '.$suffix,
            'expires_at' => now()->addYear(),
        ], $admin);
        $merchant = $store->users()->where('is_primary', true)->firstOrFail();
        $merchant->forceFill(['activation_status' => 'active', 'activated_at' => now()])->save();
        app(SubscriptionService::class)->startTrial($store, $merchant);

        return [$store, $merchant];
    }

    private function merchantRequest(User $merchant): static
    {
        Auth::forgetGuards();

        return $this->withHeaders([
            'Origin' => 'http://localhost:3000',
            'Referer' => 'http://localhost:3000/',
        ])->withSession(['auth_session_generation' => $merchant->session_generation])
            ->actingAs($merchant, 'web');
    }
}
