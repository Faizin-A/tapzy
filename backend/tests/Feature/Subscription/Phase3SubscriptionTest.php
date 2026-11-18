<?php

namespace Tests\Feature\Subscription;

use App\Models\Store;
use App\Models\User;
use App\Services\Subscription\SubscriptionService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class Phase3SubscriptionTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config(['app.key' => 'base64:YWFhYWFhYWFhYWFhYWFhYWFhYWFhYWFhYWFhYWFhYWE=']);
    }

    public function test_trial_payment_approval_and_rejection_workflow(): void
    {
        [$store, $merchant] = $this->merchantFixture('phase3');
        $superAdmin = $this->superAdminFixture();
        $service = app(SubscriptionService::class);

        $subscription = $service->startTrial($store, $superAdmin);
        $this->assertSame('trialing', $subscription->status);
        $this->assertTrue($service->canOperate($store));

        $plan = \App\Models\SubscriptionPlan::create([
            'code' => 'basic',
            'name' => 'Basic',
            'billing_period' => 'monthly',
            'price_amount' => 100000,
            'currency' => 'IDR',
            'is_active' => true,
            'sort_order' => 1,
        ]);

        $payment = $service->createPaymentRequest($store, $plan, 'monthly', $merchant, 'idem-1');
        $this->assertSame('pending', $payment->status);
        $this->assertSame('100000.00', (string) $payment->amount);

        $replay = $service->createPaymentRequest($store, $plan, 'monthly', $merchant, 'idem-1');
        $this->assertSame($payment->id, $replay->id);

        Storage::fake('local');
        $file = \Illuminate\Http\UploadedFile::fake()->create('proof.pdf', 100, 'application/pdf');
        $path = $file->store('subscription-proofs/'.$store->id, 'local');
        $submitted = $service->submitProof($payment, 'local', $path, $merchant);
        $this->assertSame('submitted', $submitted->status);

        $approved = $service->approvePayment($submitted, $superAdmin);
        $this->assertSame('approved', $approved->status);
        $this->assertSame('active', $approved->subscription->status);
        $this->assertTrue($service->canOperate($store));

        $secondPayment = $service->createPaymentRequest($store, $plan, 'monthly', $merchant, 'idem-2');
        Storage::fake('local');
        $path2 = \Illuminate\Http\UploadedFile::fake()->create('proof2.pdf', 100, 'application/pdf')->store('subscription-proofs/'.$store->id, 'local');
        $submitted2 = $service->submitProof($secondPayment, 'local', $path2, $merchant);
        $rejected = $service->rejectPayment($submitted2, 'Nominal tidak sesuai', $superAdmin);
        $this->assertSame('rejected', $rejected->status);
        $this->assertSame('Nominal tidak sesuai', $rejected->rejection_reason);
    }

    public function test_tenant_isolation_for_payments(): void
    {
        [$storeA, $merchantA] = $this->merchantFixture('tenant-a');
        [$storeB] = $this->merchantFixture('tenant-b');
        $plan = \App\Models\SubscriptionPlan::create([
            'code' => 'basic2',
            'name' => 'Basic 2',
            'billing_period' => 'monthly',
            'price_amount' => 50000,
            'currency' => 'IDR',
            'is_active' => true,
            'sort_order' => 1,
        ]);

        $service = app(\App\Services\Subscription\SubscriptionService::class);
        $created = $service->createPaymentRequest($storeA, $plan, 'monthly', $merchantA, 'tenant-idem');

        $this->assertDatabaseHas('subscription_payments', ['id' => $created->id, 'store_id' => $storeA->id]);
        $this->assertDatabaseMissing('subscription_payments', ['id' => $created->id, 'store_id' => $storeB->id]);
    }

    public function test_expired_subscription_blocks_operation(): void
    {
        [$store] = $this->merchantFixture('expired');
        $service = app(\App\Services\Subscription\SubscriptionService::class);
        $subscription = $service->startTrial($store);
        $subscription->status = 'expired';
        $subscription->current_period_end = now()->subDay();
        $subscription->save();

        $this->assertFalse($service->canOperate($store));
    }

    public function test_merchant_cannot_access_another_store_payment(): void
    {
        [$storeA, $merchantA] = $this->merchantFixture('auth-a');
        [$storeB, $merchantB] = $this->merchantFixture('auth-b');
        $plan = \App\Models\SubscriptionPlan::create([
            'code' => 'basic-auth',
            'name' => 'Basic Auth',
            'billing_period' => 'monthly',
            'price_amount' => 10000,
            'currency' => 'IDR',
            'is_active' => true,
            'sort_order' => 1,
        ]);

        $service = app(\App\Services\Subscription\SubscriptionService::class);
        $payment = $service->createPaymentRequest($storeA, $plan, 'monthly', $merchantA, 'auth-idem');

        $this->actingAs($merchantB, 'web')
            ->withSession(['auth_session_generation' => 1])
            ->withHeaders(['Origin' => 'http://localhost:3000', 'Referer' => 'http://localhost:3000/'])
            ->getJson('/api/v1/merchant/subscription/payments/'.$payment->id)
            ->assertNotFound();
    }

    public function test_customer_cannot_access_billing_endpoints(): void
    {
        $this->getJson('/api/v1/merchant/subscription')->assertUnauthorized();
    }

    private function merchantFixture(string $suffix): array
    {
        $store = Store::create([
            'name' => 'Store '.$suffix,
            'slug' => 'store-'.$suffix.'-'.bin2hex(random_bytes(3)),
            'ordering_mode' => 'queue_and_order',
            'is_active' => true,
            'expires_at' => now()->addYear(),
        ]);

        $id = \Illuminate\Support\Facades\DB::table('users')->insertGetId([
            'name' => 'Merchant',
            'email' => $suffix.'-'.bin2hex(random_bytes(4)).'@example.test',
            'username' => 'merchant-'.bin2hex(random_bytes(4)),
            'username' => 'merchant-'.bin2hex(random_bytes(4)),
            'password' => 'irrelevant',
            'role' => 'merchant',
            'store_id' => $store->id,
            'session_generation' => 1,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return [$store, \App\Models\User::query()->findOrFail($id)];
    }

    private function superAdminFixture(): \App\Models\User
    {
        $id = \Illuminate\Support\Facades\DB::table('users')->insertGetId([
            'name' => 'Super Admin',
            'email' => 'admin-'.bin2hex(random_bytes(4)).'@example.test',
            'username' => 'admin-'.bin2hex(random_bytes(4)),
            'password' => 'irrelevant',
            'role' => 'super_admin',
            'store_id' => null,
            'session_generation' => 1,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return \App\Models\User::query()->findOrFail($id);
    }
}
