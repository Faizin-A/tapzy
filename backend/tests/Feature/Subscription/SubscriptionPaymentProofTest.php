<?php

namespace Tests\Feature\Subscription;

use App\Models\Store;
use App\Models\SubscriptionPayment;
use App\Models\SubscriptionPlan;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class SubscriptionPaymentProofTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('local');
        config(['session.driver' => 'array']);
        config(['sanctum.stateful' => ['localhost:3000']]);
    }

    public function test_merchant_can_upload_proof_and_super_admin_can_download_original_content(): void
    {
        [$store, $merchant] = $this->merchantFixture('upload');
        $superAdmin = $this->superAdminFixture();
        $payment = $this->paymentFixture($store, $merchant);

        $content = 'proof-content-'.bin2hex(random_bytes(8));

        $this->actingAsDashboard($merchant)
            ->post('/api/v1/merchant/subscription/payments/'.$payment->id.'/proof', [
                'proof' => UploadedFile::fake()->createWithContent('proof.pdf', $content),
            ])
            ->assertOk();

        $payment->refresh();

        $this->assertSame('local', $payment->proof_disk);
        $this->assertIsString($payment->proof_path);
        $this->assertNotSame('', $payment->proof_path);
        Storage::disk('local')->assertExists($payment->proof_path);

        Auth::forgetGuards();

        $download = $this->actingAsDashboard($superAdmin)
            ->get('/api/v1/admin/subscription-payments/'.$payment->id.'/proof');

        $download->assertOk();
        $download->assertDownload();
        $download->assertStreamedContent($content);
    }

    public function test_unauthenticated_user_cannot_download_proof(): void
    {
        $payment = $this->submittedPaymentFixture('unauthenticated');

        $this->getJson('/api/v1/admin/subscription-payments/'.$payment->id.'/proof')
            ->assertUnauthorized();
    }

    public function test_merchant_cannot_access_admin_proof_endpoint(): void
    {
        [$store, $merchant] = $this->merchantFixture('merchant-denied');
        $payment = $this->submittedPaymentFixture('merchant-denied', $store, $merchant);

        $this->actingAsDashboard($merchant)
            ->getJson('/api/v1/admin/subscription-payments/'.$payment->id.'/proof')
            ->assertForbidden();
    }

    public function test_missing_proof_file_returns_not_found(): void
    {
        [$store, $merchant] = $this->merchantFixture('missing-file');
        $superAdmin = $this->superAdminFixture();
        $payment = $this->submittedPaymentFixture('missing-file', $store, $merchant);

        $this->assertFalse(Storage::disk('local')->exists($payment->proof_path));

        $this->actingAsDashboard($superAdmin)
            ->getJson('/api/v1/admin/subscription-payments/'.$payment->id.'/proof')
            ->assertNotFound();
    }

    public function test_payment_without_proof_returns_not_found(): void
    {
        [$store, $merchant] = $this->merchantFixture('no-proof');
        $superAdmin = $this->superAdminFixture();
        $payment = $this->paymentFixture($store, $merchant);

        $this->actingAsDashboard($superAdmin)
            ->getJson('/api/v1/admin/subscription-payments/'.$payment->id.'/proof')
            ->assertNotFound();
    }

    public function test_unavailable_disk_returns_not_found_without_leaking_internal_path(): void
    {
        [$store, $merchant] = $this->merchantFixture('missing-disk');
        $superAdmin = $this->superAdminFixture();
        $payment = $this->submittedPaymentFixture('missing-disk', $store, $merchant, 'missing-disk');

        $response = $this->actingAsDashboard($superAdmin)
            ->getJson('/api/v1/admin/subscription-payments/'.$payment->id.'/proof');

        $response->assertNotFound();
        $this->assertStringNotContainsString(storage_path(), $response->getContent());
    }

    public function test_path_traversal_attempt_returns_not_found(): void
    {
        [$store, $merchant] = $this->merchantFixture('traversal');
        $superAdmin = $this->superAdminFixture();
        $payment = $this->submittedPaymentFixture('traversal', $store, $merchant);

        $payment->update(['proof_path' => '../../.env']);

        $this->actingAsDashboard($superAdmin)
            ->getJson('/api/v1/admin/subscription-payments/'.$payment->id.'/proof')
            ->assertNotFound();
    }

    public function test_merchant_cannot_upload_proof_for_another_store_payment(): void
    {
        [$storeA, $merchantA] = $this->merchantFixture('store-owner');
        [, $merchantB] = $this->merchantFixture('store-other');
        $payment = $this->paymentFixture($storeA, $merchantA);

        $this->actingAsDashboard($merchantB)
            ->post('/api/v1/merchant/subscription/payments/'.$payment->id.'/proof', [
                'proof' => UploadedFile::fake()->createWithContent('proof.pdf', 'other-store'),
            ])
            ->assertForbidden();

        $payment->refresh();
        $this->assertNull($payment->proof_path);
    }

    /**
     * @return array{0: Store, 1: User}
     */
    private function merchantFixture(string $suffix): array
    {
        $store = Store::create([
            'name' => 'Store '.$suffix,
            'store_code' => 'TAPZY-'.strtoupper(bin2hex(random_bytes(4))),
            'slug' => 'store-'.$suffix.'-'.bin2hex(random_bytes(4)),
            'ordering_mode' => 'queue_and_order',
            'is_active' => true,
            'expires_at' => now()->addYear(),
        ]);

        $merchant = new User([
            'name' => 'Merchant '.$suffix,
            'username' => 'm-'.substr(hash('sha256', $suffix), 0, 16),
            'email' => 'merchant-'.$suffix.'-'.bin2hex(random_bytes(4)).'@example.test',
            'password' => 'correct-password',
        ]);
        $merchant->role = 'merchant';
        $merchant->store_id = $store->id;
        $merchant->is_primary = true;
        $merchant->activation_status = 'active';
        $merchant->session_generation = 1;
        $merchant->save();

        return [$store, $merchant];
    }

    private function superAdminFixture(): User
    {
        $admin = new User([
            'name' => 'Super Admin',
            'username' => 'sa-'.bin2hex(random_bytes(8)),
            'email' => 'admin-'.bin2hex(random_bytes(8)).'@example.test',
            'password' => 'correct-password',
        ]);
        $admin->role = 'super_admin';
        $admin->store_id = null;
        $admin->activation_status = 'active';
        $admin->session_generation = 1;
        $admin->save();

        return $admin;
    }

    private function paymentFixture(Store $store, User $merchant): SubscriptionPayment
    {
        $plan = SubscriptionPlan::create([
            'code' => 'plan-'.bin2hex(random_bytes(4)),
            'name' => 'Plan',
            'billing_period' => 'monthly',
            'price_amount' => 100000,
            'currency' => 'IDR',
            'is_active' => true,
            'sort_order' => 1,
        ]);

        return SubscriptionPayment::create([
            'store_id' => $store->id,
            'plan_id' => $plan->id,
            'amount' => 100000,
            'currency' => 'IDR',
            'billing_period' => 'monthly',
            'status' => 'pending',
            'idempotency_key' => hash('sha256', 'idem-'.bin2hex(random_bytes(8))),
            'submitted_by_user_id' => $merchant->id,
            'invoice_number' => 'INV-'.strtoupper(bin2hex(random_bytes(8))),
        ]);
    }

    private function submittedPaymentFixture(
        string $suffix,
        ?Store $store = null,
        ?User $merchant = null,
        string $disk = 'local',
    ): SubscriptionPayment {
        if ($store === null || $merchant === null) {
            [$store, $merchant] = $this->merchantFixture($suffix);
        }

        $payment = $this->paymentFixture($store, $merchant);
        $payment->update([
            'proof_disk' => $disk,
            'proof_path' => 'subscription-proofs/'.$store->id.'/missing-'.bin2hex(random_bytes(4)).'.pdf',
            'status' => 'submitted',
        ]);

        return $payment->refresh();
    }

    private function actingAsDashboard(User $user): static
    {
        return $this->actingAs($user, 'web')
            ->withSession([
                'auth_session_generation' => (int) ($user->session_generation ?? 1),
                'password_hash_web' => $user->getAuthPassword(),
            ])
            ->withHeaders([
                'Origin' => 'http://localhost:3000',
                'Referer' => 'http://localhost:3000/',
            ]);
    }
}
