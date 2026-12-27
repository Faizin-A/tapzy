<?php

namespace Tests\Feature\Subscription;

use App\Models\AuditLog;
use App\Models\Store;
use App\Models\SubscriptionPayment;
use App\Models\SubscriptionPlan;
use App\Models\User;
use Illuminate\Filesystem\FilesystemAdapter;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Storage;
use Mockery;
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
        $this->assertSame('submitted', $payment->status);
        $this->assertNotNull($payment->submitted_at);
        Storage::disk('local')->assertExists($payment->proof_path);

        Auth::forgetGuards();

        $adminList = $this->actingAsDashboard($superAdmin)
            ->getJson('/api/v1/admin/subscription-payments?status=submitted')
            ->assertOk()
            ->assertJsonPath('data.0.id', $payment->id)
            ->assertJsonPath('data.0.store_id', $store->id)
            ->assertJsonPath('data.0.status', 'submitted')
            ->assertJsonPath('data.0.proof_disk', 'local')
            ->assertJsonPath('data.0.proof_path', $payment->proof_path);
        $this->assertCount(1, $adminList->json('data'));

        $download = $this->actingAsDashboard($superAdmin)
            ->get('/api/v1/admin/subscription-payments/'.$payment->id.'/proof');

        $download->assertOk();
        $download->assertDownload();
        $download->assertStreamedContent($content);
    }

    public function test_36_mb_proof_is_saved_and_visible_to_super_admin_for_verification(): void
    {
        [$store, $merchant] = $this->merchantFixture('proof-large');
        $admin = $this->superAdminFixture();
        $payment = $this->paymentFixture($store, $merchant);

        $this->actingAsDashboard($merchant)
            ->post('/api/v1/merchant/subscription/payments/'.$payment->id.'/proof', [
                'proof' => UploadedFile::fake()->create('large-proof.pdf', 3600, 'application/pdf'),
            ])
            ->assertOk();

        $payment->refresh();
        $this->assertSame('submitted', $payment->status);
        $this->assertNotNull($payment->submitted_at);
        Storage::disk('local')->assertExists($payment->proof_path);

        Auth::forgetGuards();
        $this->actingAsDashboard($admin)
            ->getJson('/api/v1/admin/subscription-payments?status=submitted')
            ->assertOk()
            ->assertJsonPath('data.0.id', $payment->id)
            ->assertJsonPath('data.0.status', 'submitted')
            ->assertJsonPath('data.0.proof_path', $payment->proof_path);

        $this->actingAsDashboard($admin)
            ->get('/api/v1/admin/subscription-payments/'.$payment->id.'/proof')
            ->assertOk()
            ->assertDownload();
    }

    public function test_proof_over_five_mb_is_rejected_with_specific_validation_message(): void
    {
        [$store, $merchant] = $this->merchantFixture('proof-too-large');
        $payment = $this->paymentFixture($store, $merchant);

        $this->actingAsDashboard($merchant)
            ->postJson('/api/v1/merchant/subscription/payments/'.$payment->id.'/proof', [
                'proof' => UploadedFile::fake()->create('too-large.pdf', 5200, 'application/pdf'),
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('proof')
            ->assertJsonPath('errors.proof.0', 'Ukuran bukti pembayaran maksimal 5 MB.');

        $this->assertSame('pending', $payment->fresh()->status);
        $this->assertNull($payment->fresh()->proof_path);
        $this->assertSame([], Storage::disk('local')->allFiles('subscription-proofs'));
    }

    public function test_upload_proof_for_nonexistent_invoice_returns_not_found_without_creating_file(): void
    {
        [, $merchant] = $this->merchantFixture('proof-missing-invoice');

        $this->actingAsDashboard($merchant)
            ->post('/api/v1/merchant/subscription/payments/999999999/proof', [
                'proof' => UploadedFile::fake()->createWithContent('proof.pdf', 'unknown-invoice'),
            ])
            ->assertNotFound();

        $this->assertSame([], Storage::disk('local')->allFiles('subscription-proofs'));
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

    public function test_uploading_proof_for_processed_or_cancelled_invoice_is_rejected_without_storing_orphan_file(): void
    {
        [$store, $merchant] = $this->merchantFixture('invalid-status');

        foreach (['approved', 'rejected', 'cancelled'] as $status) {
            $payment = $this->paymentFixture($store, $merchant);
            $payment->update(['status' => $status]);

            $this->actingAsDashboard($merchant)
                ->postJson('/api/v1/merchant/subscription/payments/'.$payment->id.'/proof', [
                    'proof' => UploadedFile::fake()->createWithContent('proof.pdf', 'blocked-'.$status),
                ])
                ->assertUnprocessable();
        }

        $this->assertSame([], Storage::disk('local')->allFiles('subscription-proofs'));
    }

    public function test_replacing_proof_deletes_old_file_only_when_unreferenced_by_other_records(): void
    {
        [$store, $merchant] = $this->merchantFixture('replace-proof');
        $payment = $this->paymentFixture($store, $merchant);

        $this->actingAsDashboard($merchant)
            ->post('/api/v1/merchant/subscription/payments/'.$payment->id.'/proof', [
                'proof' => UploadedFile::fake()->createWithContent('first.pdf', 'first-proof'),
            ])
            ->assertOk();
        $firstPath = $payment->fresh()->proof_path;
        Storage::disk('local')->assertExists($firstPath);

        $this->actingAsDashboard($merchant)
            ->post('/api/v1/merchant/subscription/payments/'.$payment->id.'/proof', [
                'proof' => UploadedFile::fake()->createWithContent('second.pdf', 'second-proof'),
            ])
            ->assertOk();
        $secondPath = $payment->fresh()->proof_path;
        $this->assertNotSame($firstPath, $secondPath);
        Storage::disk('local')->assertMissing($firstPath);
        Storage::disk('local')->assertExists($secondPath);

        SubscriptionPayment::create([
            'store_id' => $store->id,
            'plan_id' => $payment->plan_id,
            'amount' => 100000,
            'currency' => 'IDR',
            'billing_period' => 'monthly',
            'status' => 'rejected',
            'proof_disk' => 'local',
            'proof_path' => $secondPath,
            'idempotency_key' => hash('sha256', 'idem-'.bin2hex(random_bytes(8))),
            'submitted_by_user_id' => $merchant->id,
            'invoice_number' => 'INV-'.strtoupper(bin2hex(random_bytes(8))),
        ]);

        $this->actingAsDashboard($merchant)
            ->post('/api/v1/merchant/subscription/payments/'.$payment->id.'/proof', [
                'proof' => UploadedFile::fake()->createWithContent('third.pdf', 'third-proof'),
            ])
            ->assertOk();
        $thirdPath = $payment->fresh()->proof_path;
        $this->assertNotSame($secondPath, $thirdPath);
        Storage::disk('local')->assertExists($secondPath);
        Storage::disk('local')->assertExists($thirdPath);
    }

    public function test_database_failure_during_proof_upload_cleans_up_new_file_and_preserves_old_file(): void
    {
        [$store, $merchant] = $this->merchantFixture('db-fail-proof');
        $payment = $this->paymentFixture($store, $merchant);

        AuditLog::creating(function (): void {
            throw new \RuntimeException('Simulated audit log failure');
        });

        try {
            $this->actingAsDashboard($merchant)
                ->post('/api/v1/merchant/subscription/payments/'.$payment->id.'/proof', [
                    'proof' => UploadedFile::fake()->createWithContent('first.pdf', 'should-cleanup'),
                ])
                ->assertStatus(500);
        } finally {
            Event::forget('eloquent.creating: '.AuditLog::class);
        }

        $payment->refresh();
        $this->assertSame('pending', $payment->status);
        $this->assertNull($payment->proof_path);
        $this->assertSame([], Storage::disk('local')->allFiles('subscription-proofs'));

        $this->actingAsDashboard($merchant)
            ->post('/api/v1/merchant/subscription/payments/'.$payment->id.'/proof', [
                'proof' => UploadedFile::fake()->createWithContent('valid.pdf', 'valid-proof'),
            ])
            ->assertOk();

        $oldPath = $payment->fresh()->proof_path;
        Storage::disk('local')->assertExists($oldPath);

        AuditLog::creating(function (): void {
            throw new \RuntimeException('Simulated audit log failure on reupload');
        });

        try {
            $this->actingAsDashboard($merchant)
                ->post('/api/v1/merchant/subscription/payments/'.$payment->id.'/proof', [
                    'proof' => UploadedFile::fake()->createWithContent('replacement.pdf', 'should-also-cleanup'),
                ])
                ->assertStatus(500);
        } finally {
            Event::forget('eloquent.creating: '.AuditLog::class);
        }

        $payment->refresh();
        $this->assertSame('submitted', $payment->status);
        $this->assertSame($oldPath, $payment->proof_path);
        Storage::disk('local')->assertExists($oldPath);
        $this->assertSame([$oldPath], Storage::disk('local')->allFiles('subscription-proofs/'.$store->id));
    }

    public function test_storage_failure_during_proof_upload_leaves_payment_unchanged(): void
    {
        [$store, $merchant] = $this->merchantFixture('storage-fail-proof');
        $payment = $this->paymentFixture($store, $merchant);

        $mockDisk = Mockery::mock(FilesystemAdapter::class);
        $mockDisk->shouldReceive('putFileAs')->once()->andReturn(false);
        Storage::set('local', $mockDisk);

        $this->actingAsDashboard($merchant)
            ->post('/api/v1/merchant/subscription/payments/'.$payment->id.'/proof', [
                'proof' => UploadedFile::fake()->createWithContent('proof.pdf', 'storage-error'),
            ])
            ->assertStatus(500);

        $payment->refresh();
        $this->assertSame('pending', $payment->status);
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
