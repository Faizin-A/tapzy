<?php

namespace Tests\Feature;

use App\Models\MerchantNotification;
use App\Models\Store;
use App\Models\User;
use App\Services\Notification\StoreExpiryWarningService;
use Illuminate\Support\Facades\Auth;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class StoreExpiryNotificationTest extends TestCase
{
    use RefreshDatabase;

    public function test_warning_is_persisted_once_for_primary_merchant_and_can_be_marked_read(): void
    {
        $store = Store::query()->create(['name' => 'Expiring Shop', 'slug' => 'expiring-shop', 'is_active' => true, 'expires_at' => now()->addDays(14)]);
        $primary = User::factory()->merchant($store)->create(['is_primary' => true]);
        $secondary = User::factory()->merchant($store)->create(['is_primary' => false]);
        $admin = User::factory()->superAdmin()->create();
        $service = app(StoreExpiryWarningService::class);

        $first = $service->send($store, $admin);
        $second = $service->send($store, $admin);

        self::assertTrue($first['created']);
        self::assertFalse($second['created']);
        self::assertSame($primary->id, $first['notification']->recipient_user_id);
        self::assertNotSame($secondary->id, $first['notification']->recipient_user_id);
        self::assertSame(1, MerchantNotification::query()->count());
        self::assertNotNull($service->markRead($first['notification'], $primary)->read_at);
    }

    public function test_warning_requires_store_to_be_within_threshold(): void
    {
        $store = Store::query()->create(['name' => 'No Primary Shop', 'slug' => 'no-primary-shop', 'is_active' => true, 'expires_at' => now()->addDays(60)]);
        $admin = User::factory()->superAdmin()->create();

        $this->expectException(\Illuminate\Validation\ValidationException::class);
        app(StoreExpiryWarningService::class)->send($store, $admin);
    }

    public function test_expiry_warning_is_not_sent_to_an_arbitrary_merchant_when_no_primary_exists(): void
    {
        $store = Store::query()->create(['name' => 'No Primary Shop', 'slug' => 'no-primary-in-threshold', 'is_active' => true, 'expires_at' => now()->addDays(14)]);
        $secondary = User::factory()->merchant($store)->create(['is_primary' => false]);
        $admin = User::factory()->superAdmin()->create();

        $this->adminRequest($admin)->postJson("/api/v1/admin/stores/{$store->id}/expiry-warning")
            ->assertUnprocessable()
            ->assertJsonValidationErrors('merchant')
            ->assertJsonPath('errors.merchant.0', 'Primary merchant aktif belum ditetapkan untuk toko ini.');

        self::assertSame(0, MerchantNotification::query()->count());
        $this->merchantRequest($secondary)->getJson('/api/v1/merchant/notifications')->assertOk()->assertJsonPath('data', []);
    }

    public function test_admin_warning_endpoint_persists_and_merchant_inbox_is_recipient_scoped(): void
    {
        $store = Store::query()->create(['name' => 'Inbox Shop', 'slug' => 'inbox-shop', 'is_active' => true, 'expires_at' => now()->addDays(12)]);
        $primary = User::factory()->merchant($store)->create(['is_primary' => true]);
        $other = User::factory()->merchant($store)->create(['is_primary' => false]);
        $admin = User::factory()->superAdmin()->create();

        $this->adminRequest($admin)->postJson("/api/v1/admin/stores/{$store->id}/expiry-warning")
            ->assertCreated()->assertJsonPath('created', true);
        $notification = MerchantNotification::query()->firstOrFail();
        $history = $this->adminRequest($admin)->getJson('/api/v1/admin/notifications')->assertOk();
        $history->assertJsonPath('data.0.recipient.id', $primary->id);
        $this->merchantRequest($other)->getJson('/api/v1/merchant/notifications')->assertOk()->assertJsonPath('data', []);
        $this->merchantRequest($primary)->getJson('/api/v1/merchant/notifications')->assertOk()->assertJsonPath('data.0.id', $notification->id);
        $this->merchantRequest($other)->patchJson("/api/v1/merchant/notifications/{$notification->id}/read")->assertNotFound();
        $readResponse = $this->merchantRequest($primary)->patchJson("/api/v1/merchant/notifications/{$notification->id}/read")->assertOk();
        $readResponse->assertJsonPath('is_read', true);
    }

    private function adminRequest(User $admin): static
    {
        Auth::forgetGuards();
        app('session')->forgetDrivers();
        return $this->withHeaders(['Origin' => 'http://localhost:3000', 'Referer' => 'http://localhost:3000/'])
            ->withSession(['auth_session_generation' => 1])->actingAs($admin, 'web');
    }

    private function merchantRequest(User $merchant): static
    {
        Auth::forgetGuards();
        app('session')->forgetDrivers();
        return $this->withHeaders(['Origin' => 'http://localhost:3000', 'Referer' => 'http://localhost:3000/'])
            ->withSession(['auth_session_generation' => 1])->actingAs($merchant, 'web');
    }
}
