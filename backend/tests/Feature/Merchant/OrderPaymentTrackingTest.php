<?php

namespace Tests\Feature\Merchant;

use App\Models\Store;
use App\Models\User;
use App\Services\Store\StoreManagementService;
use App\Services\Subscription\SubscriptionService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class OrderPaymentTrackingTest extends TestCase
{
    use RefreshDatabase;

    public function test_unpaid_order_cannot_be_called_and_customer_sees_payment_status_after_paid(): void
    {
        [$store, $merchant] = $this->merchantFixture('payment-call');
        $productId = $this->createProduct($store);

        $this->merchantRequest($merchant)->postJson('/api/v1/merchant/queue-session')->assertOk();
        $created = $this->merchantRequest($merchant)
            ->withHeader('Idempotency-Key', '00000000-0000-4000-8000-000000000201')
            ->postJson('/api/v1/merchant/queues/manual', [
                'customer_name' => 'Pelanggan Uji',
                'items' => [['product_id' => $productId, 'quantity' => 1]],
            ])
            ->assertCreated()
            ->assertJsonPath('data.order.payment_status', 'unpaid');

        $queueId = (int) $created->json('data.id');
        $token = Crypt::decryptString((string) DB::table('queues')->where('id', $queueId)->value('access_token_ciphertext'));

        $this->merchantRequest($merchant)
            ->postJson('/api/v1/merchant/queues/next/call')
            ->assertConflict()
            ->assertJsonPath('message', 'Tidak ada antrean yang sudah dibayar. Tandai sudah bayar terlebih dahulu.');

        $this->getJson("/api/v1/public/queues/{$token}")
            ->assertOk()
            ->assertJsonPath('data.order.payment_status', 'unpaid');

        $updated = $this->merchantRequest($merchant)
            ->patchJson("/api/v1/merchant/queues/{$queueId}/order-payment", ['payment_status' => 'paid'])
            ->assertOk()
            ->assertJsonPath('data.order.payment_status', 'paid');
        $this->assertNotNull($updated->json('data.order.paid_at'));

        $this->getJson("/api/v1/public/queues/{$token}")
            ->assertOk()
            ->assertJsonPath('data.order.payment_status', 'paid');

        $this->merchantRequest($merchant)
            ->postJson('/api/v1/merchant/queues/next/call')
            ->assertOk()
            ->assertJsonPath('data.status', 'in_service');

        $this->merchantRequest($merchant)
            ->patchJson("/api/v1/merchant/queues/{$queueId}/order-payment", ['payment_status' => 'unpaid'])
            ->assertOk()
            ->assertJsonPath('data.order.payment_status', 'unpaid')
            ->assertJsonPath('data.order.paid_at', null);
    }

    public function test_call_next_skips_unpaid_order_and_calls_next_paid_queue(): void
    {
        [$store, $merchant] = $this->merchantFixture('payment-skip-unpaid');
        $productId = $this->createProduct($store);

        $this->merchantRequest($merchant)->postJson('/api/v1/merchant/queue-session')->assertOk();
        $unpaid = $this->createManualOrder($merchant, $productId, '00000000-0000-4000-8000-000000000202');
        $paid = $this->createManualOrder($merchant, $productId, '00000000-0000-4000-8000-000000000203');

        $this->merchantRequest($merchant)
            ->patchJson("/api/v1/merchant/queues/{$paid}/order-payment", ['payment_status' => 'paid'])
            ->assertOk();

        $this->merchantRequest($merchant)
            ->postJson('/api/v1/merchant/queues/next/call')
            ->assertOk()
            ->assertJsonPath('data.id', $paid)
            ->assertJsonPath('data.status', 'in_service');

        $this->assertDatabaseHas('queues', ['id' => $unpaid, 'status' => 'waiting']);
    }

    public function test_payment_update_is_tenant_scoped_and_validated(): void
    {
        [$storeA, $merchantA] = $this->merchantFixture('payment-tenant-a');
        [$storeB, $merchantB] = $this->merchantFixture('payment-tenant-b');
        $productId = $this->createProduct($storeA);

        $this->merchantRequest($merchantA)->postJson('/api/v1/merchant/queue-session')->assertOk();
        $queueId = $this->createManualOrder($merchantA, $productId, '00000000-0000-4000-8000-000000000204');

        $this->merchantRequest($merchantB)
            ->patchJson("/api/v1/merchant/queues/{$queueId}/order-payment", ['payment_status' => 'paid'])
            ->assertNotFound();

        $this->merchantRequest($merchantA)
            ->patchJson("/api/v1/merchant/queues/{$queueId}/order-payment", ['payment_status' => 'refunded'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('payment_status');

        $this->assertDatabaseHas('orders', [
            'queue_id' => $queueId,
            'payment_status' => 'unpaid',
            'paid_at' => null,
        ]);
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
        $merchant->refresh();
        app(SubscriptionService::class)->startTrial($store, $merchant);

        return [$store, $merchant];
    }

    private function createProduct(Store $store): int
    {
        return (int) DB::table('products')->insertGetId([
            'store_id' => $store->id,
            'name' => 'Kopi Uji',
            'price' => '12000.00',
            'is_active' => true,
            'is_available' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    private function createManualOrder(User $merchant, int $productId, string $key): int
    {
        $response = $this->merchantRequest($merchant)
            ->withHeader('Idempotency-Key', $key)
            ->postJson('/api/v1/merchant/queues/manual', [
                'customer_name' => 'Pelanggan Uji',
                'items' => [['product_id' => $productId, 'quantity' => 1]],
            ])
            ->assertCreated();

        return (int) $response->json('data.id');
    }

    private function merchantRequest(User $merchant): static
    {
        Auth::forgetGuards();
        $this->flushSession();

        return $this->withHeaders([
            'Origin' => 'http://localhost:3000',
            'Referer' => 'http://localhost:3000/',
        ])->withSession(['auth_session_generation' => $merchant->session_generation])
            ->actingAs($merchant, 'web');
    }
}
