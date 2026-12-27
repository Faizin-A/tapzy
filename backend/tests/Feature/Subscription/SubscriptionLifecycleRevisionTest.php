<?php

namespace Tests\Feature\Subscription;

use App\Exceptions\SubscriptionExpiredException;
use App\Models\Store;
use App\Models\StoreSubscription;
use App\Models\SubscriptionPayment;
use App\Models\SubscriptionPlan;
use App\Models\SubscriptionPlanLimit;
use App\Models\User;
use App\Services\Customer\CustomerOrderCreationService;
use App\Services\Subscription\SubscriptionService;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class SubscriptionLifecycleRevisionTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('local');
        config(['session.driver' => 'array']);
        config(['sanctum.stateful' => ['localhost:3000']]);
    }

    public function test_store_creation_does_not_start_trial_and_trial_can_only_start_once(): void
    {
        [$store, $merchant] = $this->merchantFixture('trial-once');
        $service = app(SubscriptionService::class);

        $this->assertSame(0, StoreSubscription::query()->where('store_id', $store->id)->count());
        $this->assertNull($store->fresh()->trial_used_at);

        $trial = $service->startTrial($store, $merchant);

        $this->assertSame('trialing', $trial->status);
        $this->assertTrue((bool) $trial->is_current);
        $this->assertNotNull($store->fresh()->trial_used_at);
        $this->assertTrue($trial->current_period_end->between(now()->addDays(6), now()->addDays(8)));
        $this->assertTrue($service->canOperate($store->fresh()));

        $again = $service->startTrial($store->fresh(), $merchant);
        $this->assertSame($trial->id, $again->id);

        $trial->is_current = null;
        $trial->status = 'expired';
        $trial->current_period_end = now()->subDay();
        $trial->save();

        $this->expectException(ValidationException::class);
        $service->startTrial($store->fresh(), $merchant);
    }

    public function test_merchant_cannot_start_self_service_trial(): void
    {
        [$store, $merchant] = $this->merchantFixture('no-self-trial');

        $this->merchantRequest($merchant)
            ->postJson('/api/v1/merchant/subscription/trial')
            ->assertNotFound();

        $this->merchantRequest($merchant)
            ->postJson('/api/v1/admin/stores/'.$store->id.'/trial')
            ->assertForbidden();

        $this->assertSame(0, StoreSubscription::query()->where('store_id', $store->id)->count());
        $this->assertNull($store->fresh()->trial_used_at);

        $this->merchantRequest($merchant)->getJson('/api/v1/merchant/subscription')
            ->assertOk()
            ->assertJsonMissingPath('data.trial_available');
    }

    public function test_super_admin_can_still_start_trial_via_admin_route(): void
    {
        [$store] = $this->merchantFixture('admin-trial');
        $admin = $this->superAdminFixture();

        $this->adminRequest($admin)
            ->postJson('/api/v1/admin/stores/'.$store->id.'/trial')
            ->assertOk()
            ->assertJsonPath('data.status', 'trialing');

        $subscription = StoreSubscription::query()
            ->where('store_id', $store->id)
            ->where('is_current', true)
            ->firstOrFail();

        $this->assertSame('trialing', $subscription->status);
        $this->assertTrue($subscription->current_period_end->between(now()->addDays(6), now()->addDays(8)));
        $this->assertNotNull($store->fresh()->trial_used_at);
        $this->assertTrue(app(SubscriptionService::class)->canOperate($store->fresh()));
    }

    public function test_monthly_and_yearly_prices_are_snapshotted_on_invoice(): void
    {
        [$store, $merchant] = $this->merchantFixture('prices');
        $admin = $this->superAdminFixture();
        $service = app(SubscriptionService::class);
        $plan = $this->plan('price-plan', 100000, 1000000);

        $monthly = $service->createPaymentRequest($store, $plan, 'monthly', $merchant, 'price-monthly');
        $this->assertSame('100000.00', (string) $monthly->amount);
        $this->assertSame('monthly', $monthly->billing_period);
        $service->approvePayment($this->submitProof($service, $monthly, $merchant), $admin);

        $yearly = $service->createPaymentRequest($store, $plan, 'yearly', $merchant, 'price-yearly');
        $this->assertSame('1000000.00', (string) $yearly->amount);
        $this->assertSame('yearly', $yearly->billing_period);

        $plan->update(['price_monthly' => 250000, 'price_yearly' => 2500000]);
        $this->assertSame('100000.00', (string) $monthly->fresh()->amount);
        $this->assertSame('1000000.00', (string) $yearly->fresh()->amount);

        $service->approvePayment($this->submitProof($service, $yearly, $merchant), $admin);
        $next = $service->createPaymentRequest($store->fresh(), $plan->fresh(), 'monthly', $merchant, 'price-next');
        $this->assertSame('250000.00', (string) $next->amount);
    }

    public function test_approval_replaces_active_period_and_is_idempotent(): void
    {
        [$store, $merchant] = $this->merchantFixture('replace');
        $admin = $this->superAdminFixture();
        $service = app(SubscriptionService::class);
        $plan = $this->plan('replace-plan', 100000, 1000000);
        $trial = $service->startTrial($store, $merchant);

        $first = $service->createPaymentRequest($store, $plan, 'monthly', $merchant, 'replace-first');
        $approved = $service->approvePayment($this->submitProof($service, $first, $merchant), $admin);

        $trial->refresh();
        $this->assertNull($trial->is_current);
        $this->assertSame('trialing', $trial->status);
        $this->assertSame(1, StoreSubscription::query()->where('store_id', $store->id)->where('is_current', true)->count());
        $this->assertTrue($approved->subscription->current_period_start->diffInMinutes(now()) < 1);
        $this->assertTrue($approved->subscription->current_period_end->between(now()->addMonthsNoOverflow(1)->subDay(), now()->addMonthsNoOverflow(1)->addDay()));

        $replay = $service->approvePayment($approved->fresh(), $admin);
        $this->assertSame($approved->subscription_id, $replay->subscription_id);
        $this->assertSame(1, StoreSubscription::query()->where('store_id', $store->id)->where('is_current', true)->count());

        $second = $service->createPaymentRequest($store->fresh(), $plan, 'monthly', $merchant, 'replace-second');
        $secondApproved = $service->approvePayment($this->submitProof($service, $second, $merchant), $admin);

        $this->assertSame(1, StoreSubscription::query()->where('store_id', $store->id)->where('is_current', true)->count());
        $this->assertNull($approved->subscription->fresh()->is_current);
        $this->assertSame('active', $secondApproved->subscription->status);
        $this->assertTrue($secondApproved->subscription->current_period_start->gte($approved->subscription->current_period_start));
    }

    public function test_late_approval_starts_period_at_approval_time(): void
    {
        [$store, $merchant] = $this->merchantFixture('late-approval');
        $admin = $this->superAdminFixture();
        $service = app(SubscriptionService::class);
        $plan = $this->plan('late-plan', 100000, 1000000);
        $payment = $service->createPaymentRequest($store, $plan, 'monthly', $merchant, 'late-payment');
        DB::table('subscription_payments')->where('id', $payment->id)->update(['created_at' => now()->subDays(10)]);

        $approved = $service->approvePayment($this->submitProof($service, $payment->fresh(), $merchant), $admin);

        $this->assertTrue($approved->subscription->current_period_start->diffInMinutes(now()) < 1);
        $this->assertTrue($approved->subscription->current_period_end->between(now()->addMonthsNoOverflow(1)->subDay(), now()->addMonthsNoOverflow(1)->addDay()));
    }

    public function test_reactivation_uses_remaining_period_and_expired_subscription_requires_new_grant(): void
    {
        [$store, $merchant] = $this->merchantFixture('reactivate');
        $admin = $this->superAdminFixture();
        $service = app(SubscriptionService::class);
        $trial = $service->startTrial($store, $merchant);
        $remainingEnd = $trial->current_period_end;

        $suspended = $service->suspend($trial, 'Pemeriksaan', $admin);
        $this->assertFalse($service->canOperate($store->fresh()));

        $reactivated = $service->reactivate($suspended, $admin);
        $this->assertSame('trialing', $reactivated->status);
        $this->assertTrue($reactivated->current_period_end->equalTo($remainingEnd));
        $this->assertTrue($service->canOperate($store->fresh()));

        $suspendedAgain = $service->suspend($reactivated, 'Kedaluwarsa', $admin);
        $suspendedAgain->current_period_end = now()->subMinute();
        $suspendedAgain->save();

        $this->expectException(ValidationException::class);
        $service->reactivate($suspendedAgain->fresh(), $admin);
    }

    public function test_one_pending_invoice_per_store_and_idempotency_payload_is_checked(): void
    {
        [$store, $merchant] = $this->merchantFixture('pending');
        $service = app(SubscriptionService::class);
        $planA = $this->plan('pending-a', 100000, 1000000);
        $planB = $this->plan('pending-b', 200000, 2000000);

        $payment = $service->createPaymentRequest($store, $planA, 'monthly', $merchant, 'pending-idem');
        $same = $service->createPaymentRequest($store, $planA, 'monthly', $merchant, 'pending-other-idem');
        $this->assertSame($payment->id, $same->id);

        try {
            $service->createPaymentRequest($store, $planB, 'yearly', $merchant, 'pending-different');
            $this->fail('Expected one pending invoice constraint.');
        } catch (ValidationException) {
            $this->assertSame(1, SubscriptionPayment::query()->where('store_id', $store->id)->whereIn('status', ['pending', 'submitted'])->count());
        }

        $this->expectException(ValidationException::class);
        $service->createPaymentRequest($store, $planB, 'monthly', $merchant, 'pending-idem');
    }

    public function test_historical_subscription_cannot_be_extended_suspended_or_reactivated(): void
    {
        [$store, $merchant] = $this->merchantFixture('historical');
        $admin = $this->superAdminFixture();
        $service = app(SubscriptionService::class);
        $plan = $this->plan('historical-plan', 100000, 1000000);
        $trial = $service->startTrial($store, $merchant);

        $payment = $service->createPaymentRequest($store, $plan, 'monthly', $merchant, 'historical-payment');
        $service->approvePayment($this->submitProof($service, $payment, $merchant), $admin);
        $historical = $trial->fresh();

        $this->assertFalse((bool) $historical->is_current);

        foreach ([
            fn () => $service->extend($historical, 7, $admin),
            fn () => $service->suspend($historical, 'Tes', $admin),
            fn () => $service->reactivate($historical, $admin),
        ] as $action) {
            try {
                $action();
                $this->fail('Historical subscription action should be rejected.');
            } catch (ValidationException) {
                $this->assertTrue(true);
            }
        }
    }

    public function test_expired_merchant_can_access_recovery_pages_but_not_operational_routes(): void
    {
        [$store, $merchant] = $this->merchantFixture('recovery');
        $service = app(SubscriptionService::class);
        $trial = $service->startTrial($store, $merchant);
        $trial->status = 'expired';
        $trial->current_period_end = now()->subDay();
        $trial->save();

        $this->merchantRequest($merchant)->getJson('/api/v1/merchant/subscription')
            ->assertOk()
            ->assertJsonPath('data.can_operate', false)
            ->assertJsonMissingPath('data.trial_available');

        $this->merchantRequest($merchant)->getJson('/api/v1/merchant/subscription/plans')->assertOk();
        $this->merchantRequest($merchant)->getJson('/api/v1/merchant/queues')->assertForbidden();
    }

    public function test_merchant_cannot_use_admin_activation_but_super_admin_can(): void
    {
        [$store, $merchant] = $this->merchantFixture('manual-activate');
        $admin = $this->superAdminFixture();
        $plan = $this->plan('manual-plan', 100000, 1000000);
        $payload = ['plan_id' => $plan->id, 'billing_period' => 'monthly', 'reason' => 'Grant awal'];

        $this->merchantRequest($merchant)->postJson('/api/v1/admin/stores/'.$store->id.'/subscription/activate', $payload)
            ->assertForbidden();
        $this->assertSame(0, StoreSubscription::query()->where('store_id', $store->id)->count());

        $this->adminRequest($admin)->postJson('/api/v1/admin/stores/'.$store->id.'/subscription/activate', $payload)
            ->assertOk()
            ->assertJsonPath('data.status', 'active');

        $this->assertSame(1, StoreSubscription::query()->where('store_id', $store->id)->where('is_current', true)->count());
        $this->assertTrue(app(SubscriptionService::class)->canOperate($store->fresh()));
    }

    public function test_public_order_creation_is_blocked_when_subscription_expired(): void
    {
        [$store, $merchant] = $this->merchantFixture('public-order-block');
        $service = app(SubscriptionService::class);
        $trial = $service->startTrial($store, $merchant);
        $trial->status = 'expired';
        $trial->current_period_end = now()->subDay();
        $trial->save();

        $token = str_repeat('a', 40);
        $sessionId = DB::table('queue_sessions')->insertGetId([
            'store_id' => $store->id,
            'session_code' => 'QS-'.bin2hex(random_bytes(4)),
            'session_date' => now()->toDateString(),
            'last_queue_number' => 1,
            'status' => 'active',
            'opened_at' => now(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        DB::table('queues')->insert([
            'store_id' => $store->id,
            'queue_session_id' => $sessionId,
            'queue_number' => 1,
            'formatted_number' => 'A-001',
            'source' => 'nfc',
            'access_token_hash' => hash('sha256', $token),
            'status' => 'waiting',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $productId = DB::table('products')->insertGetId([
            'store_id' => $store->id,
            'name' => 'Kopi',
            'price' => 10000,
            'is_available' => true,
            'is_active' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->expectException(SubscriptionExpiredException::class);
        app(CustomerOrderCreationService::class)->create($token, [
            'items' => [['product_id' => $productId, 'quantity' => 1]],
        ]);
    }

    public function test_super_admin_can_create_plan_with_separate_monthly_and_yearly_prices(): void
    {
        $admin = $this->superAdminFixture();

        $this->adminRequest($admin)->postJson('/api/v1/admin/subscription-plans', [
            'code' => 'admin-created',
            'name' => 'Admin Created',
            'price_monthly' => 125000,
            'price_yearly' => 1200000,
            'currency' => 'IDR',
            'is_active' => true,
            'limits' => [
                ['limit_key' => 'outlets', 'limit_value' => 2],
            ],
        ])->assertCreated()
            ->assertJsonPath('data.price_monthly', '125000.00')
            ->assertJsonPath('data.limits.0.limit_key', 'outlets');

        $this->assertDatabaseHas('subscription_plans', [
            'code' => 'admin-created',
            'billing_period' => 'monthly',
            'price_monthly' => 125000,
            'price_yearly' => 1200000,
        ]);
        $this->assertDatabaseHas('subscription_plan_limits', [
            'limit_key' => 'outlets',
            'limit_value' => 2,
        ]);
    }

    public function test_super_admin_can_update_plan_with_valid_limits(): void
    {
        $admin = $this->superAdminFixture();

        $created = $this->adminRequest($admin)->postJson('/api/v1/admin/subscription-plans', [
            'code' => 'atomic-update-ok',
            'name' => 'Initial Plan',
            'price_monthly' => 100000,
            'price_yearly' => 1000000,
            'currency' => 'IDR',
            'is_active' => true,
            'limits' => [
                ['limit_key' => 'outlets', 'limit_value' => 2],
                ['limit_key' => 'products', 'limit_value' => 50],
            ],
        ])->assertCreated();

        $planId = $created->json('data.id');

        $this->adminRequest($admin)->patchJson('/api/v1/admin/subscription-plans/'.$planId, [
            'name' => 'Updated Plan',
            'price_monthly' => 150000,
            'limits' => [
                ['limit_key' => 'outlets', 'limit_value' => 5],
                ['limit_key' => 'staff', 'limit_value' => 10],
            ],
        ])->assertOk()
            ->assertJsonPath('data.name', 'Updated Plan')
            ->assertJsonPath('data.price_monthly', '150000.00');

        $this->assertDatabaseHas('subscription_plans', [
            'id' => $planId,
            'name' => 'Updated Plan',
            'price_monthly' => 150000,
        ]);
        $this->assertSame(2, SubscriptionPlanLimit::query()->where('plan_id', $planId)->count());
        $this->assertDatabaseHas('subscription_plan_limits', [
            'plan_id' => $planId,
            'limit_key' => 'outlets',
            'limit_value' => 5,
        ]);
        $this->assertDatabaseHas('subscription_plan_limits', [
            'plan_id' => $planId,
            'limit_key' => 'staff',
            'limit_value' => 10,
        ]);
        $this->assertDatabaseMissing('subscription_plan_limits', [
            'plan_id' => $planId,
            'limit_key' => 'products',
        ]);
    }

    public function test_plan_create_and_update_reject_duplicate_limit_keys_without_mutating_existing_data(): void
    {
        $admin = $this->superAdminFixture();

        $this->adminRequest($admin)->postJson('/api/v1/admin/subscription-plans', [
            'code' => 'dup-limit-create',
            'name' => 'Duplicate Limit Plan',
            'price_monthly' => 100000,
            'price_yearly' => 1000000,
            'currency' => 'IDR',
            'limits' => [
                ['limit_key' => 'outlets', 'limit_value' => 2],
                ['limit_key' => 'OUTLETS', 'limit_value' => 5],
            ],
        ])->assertUnprocessable()
            ->assertJsonValidationErrors(['limits.0.limit_key', 'limits.1.limit_key']);

        $this->assertDatabaseMissing('subscription_plans', ['code' => 'dup-limit-create']);
        $this->assertSame(0, SubscriptionPlanLimit::query()->count());

        $created = $this->adminRequest($admin)->postJson('/api/v1/admin/subscription-plans', [
            'code' => 'dup-limit-existing',
            'name' => 'Original Plan',
            'price_monthly' => 100000,
            'price_yearly' => 1000000,
            'currency' => 'IDR',
            'limits' => [
                ['limit_key' => 'outlets', 'limit_value' => 2],
                ['limit_key' => 'products', 'limit_value' => 50],
            ],
        ])->assertCreated();

        $planId = $created->json('data.id');

        $this->adminRequest($admin)->patchJson('/api/v1/admin/subscription-plans/'.$planId, [
            'name' => 'Should Not Overwrite',
            'limits' => [
                ['limit_key' => 'staff', 'limit_value' => 3],
                ['limit_key' => 'staff', 'limit_value' => 6],
            ],
        ])->assertUnprocessable()
            ->assertJsonValidationErrors(['limits.0.limit_key', 'limits.1.limit_key']);

        $this->assertDatabaseHas('subscription_plans', [
            'id' => $planId,
            'name' => 'Original Plan',
        ]);
        $this->assertSame(2, SubscriptionPlanLimit::query()->where('plan_id', $planId)->count());
        $this->assertDatabaseHas('subscription_plan_limits', [
            'plan_id' => $planId,
            'limit_key' => 'outlets',
            'limit_value' => 2,
        ]);
        $this->assertDatabaseHas('subscription_plan_limits', [
            'plan_id' => $planId,
            'limit_key' => 'products',
            'limit_value' => 50,
        ]);
    }

    public function test_plan_create_rolls_back_when_saving_limit_fails(): void
    {
        $admin = $this->superAdminFixture();

        SubscriptionPlanLimit::creating(function (SubscriptionPlanLimit $limit): void {
            if ($limit->limit_key === 'fail_limit') {
                throw new \RuntimeException('Simulated limit save failure');
            }
        });

        try {
            $this->adminRequest($admin)->postJson('/api/v1/admin/subscription-plans', [
                'code' => 'atomic-create-fail',
                'name' => 'Atomic Create Fail',
                'price_monthly' => 100000,
                'price_yearly' => 1000000,
                'currency' => 'IDR',
                'limits' => [
                    ['limit_key' => 'outlets', 'limit_value' => 2],
                    ['limit_key' => 'fail_limit', 'limit_value' => 1],
                ],
            ])->assertStatus(500);
        } finally {
            Event::forget('eloquent.creating: '.SubscriptionPlanLimit::class);
        }

        $this->assertDatabaseMissing('subscription_plans', ['code' => 'atomic-create-fail']);
        $this->assertSame(0, SubscriptionPlanLimit::query()->count());
        $this->assertDatabaseMissing('audit_logs', ['action' => 'subscription.plan_created']);
    }

    public function test_plan_update_rolls_back_plan_and_limits_when_saving_new_limit_fails(): void
    {
        $admin = $this->superAdminFixture();

        $created = $this->adminRequest($admin)->postJson('/api/v1/admin/subscription-plans', [
            'code' => 'atomic-update-fail',
            'name' => 'Initial Name',
            'price_monthly' => 100000,
            'price_yearly' => 1000000,
            'currency' => 'IDR',
            'limits' => [
                ['limit_key' => 'outlets', 'limit_value' => 2],
                ['limit_key' => 'products', 'limit_value' => 50],
            ],
        ])->assertCreated();

        $planId = $created->json('data.id');

        SubscriptionPlanLimit::creating(function (SubscriptionPlanLimit $limit): void {
            if ($limit->limit_key === 'fail_limit') {
                throw new \RuntimeException('Simulated limit update failure');
            }
        });

        try {
            $this->adminRequest($admin)->patchJson('/api/v1/admin/subscription-plans/'.$planId, [
                'name' => 'Broken Update',
                'price_monthly' => 250000,
                'limits' => [
                    ['limit_key' => 'staff', 'limit_value' => 10],
                    ['limit_key' => 'fail_limit', 'limit_value' => 1],
                ],
            ])->assertStatus(500);
        } finally {
            Event::forget('eloquent.creating: '.SubscriptionPlanLimit::class);
        }

        $this->assertDatabaseHas('subscription_plans', [
            'id' => $planId,
            'name' => 'Initial Name',
            'price_monthly' => 100000,
        ]);
        $this->assertSame(2, SubscriptionPlanLimit::query()->where('plan_id', $planId)->count());
        $this->assertDatabaseHas('subscription_plan_limits', [
            'plan_id' => $planId,
            'limit_key' => 'outlets',
            'limit_value' => 2,
        ]);
        $this->assertDatabaseHas('subscription_plan_limits', [
            'plan_id' => $planId,
            'limit_key' => 'products',
            'limit_value' => 50,
        ]);
        $this->assertDatabaseMissing('subscription_plan_limits', [
            'plan_id' => $planId,
            'limit_key' => 'staff',
        ]);
        $this->assertDatabaseMissing('audit_logs', [
            'action' => 'subscription.plan_updated',
            'entity_id' => $planId,
        ]);
    }

    public function test_approval_does_not_change_store_expiry_or_active_status(): void
    {
        [$store, $merchant] = $this->merchantFixture('store-separation');
        $admin = $this->superAdminFixture();
        $service = app(SubscriptionService::class);
        $plan = $this->plan('separation-plan', 100000, 1000000);
        $expiry = $store->fresh()->expires_at;
        $store->update(['is_active' => false]);

        $payment = $service->createPaymentRequest($store->fresh(), $plan, 'monthly', $merchant, 'separation-payment');
        $service->approvePayment($this->submitProof($service, $payment, $merchant), $admin);

        $this->assertFalse($store->fresh()->is_active);
        $this->assertTrue($expiry->equalTo($store->fresh()->expires_at));
        $this->assertFalse($service->canOperate($store->fresh()));
    }

    public function test_submitted_proof_can_be_replaced_before_approval(): void
    {
        [$store, $merchant] = $this->merchantFixture('reupload');
        $service = app(SubscriptionService::class);
        $plan = $this->plan('reupload-plan', 100000, 1000000);
        $payment = $service->createPaymentRequest($store, $plan, 'monthly', $merchant, 'reupload-payment');

        $first = $this->submitProof($service, $payment, $merchant);
        $second = $this->submitProof($service, $first, $merchant, 'proof-replacement.pdf');

        $this->assertSame('submitted', $second->status);
        $this->assertNotSame($first->proof_path, $second->proof_path);
        Storage::disk('local')->assertExists($second->proof_path);
    }

    public function test_migration_prioritizes_submitted_over_newer_pending_and_preserves_history_and_proofs(): void
    {
        [$storeA, $merchantA] = $this->merchantFixture('mig-a');
        [$storeB, $merchantB] = $this->merchantFixture('mig-b');
        [$storeC, $merchantC] = $this->merchantFixture('mig-c');
        [$storeD, $merchantD] = $this->merchantFixture('mig-d');

        $migration = require database_path('migrations/2026_12_07_000000_add_subscription_billing_period_prices_and_pending_constraint.php');
        $migration->down();

        $legacyPlanId = DB::table('subscription_plans')->insertGetId([
            'code' => 'legacy-plan',
            'name' => 'Legacy Plan',
            'description' => 'Legacy',
            'billing_period' => 'monthly',
            'price_amount' => 150000,
            'currency' => 'IDR',
            'is_active' => true,
            'sort_order' => 1,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $insertPayment = function (int $storeId, int $userId, string $status, string $invoice, array $extra = []) use ($legacyPlanId): int {
            return (int) DB::table('subscription_payments')->insertGetId(array_merge([
                'store_id' => $storeId,
                'subscription_id' => null,
                'plan_id' => $legacyPlanId,
                'amount' => 150000,
                'currency' => 'IDR',
                'billing_period' => 'monthly',
                'period_start' => null,
                'period_end' => null,
                'status' => $status,
                'payment_method' => 'manual',
                'proof_disk' => null,
                'proof_path' => null,
                'idempotency_key' => hash('sha256', $invoice),
                'submitted_by_user_id' => $userId,
                'verified_by_user_id' => null,
                'submitted_at' => null,
                'verified_at' => null,
                'rejection_reason' => null,
                'invoice_number' => $invoice,
                'created_at' => now(),
                'updated_at' => now(),
            ], $extra));
        };

        $proofA = UploadedFile::fake()->create('proof-a.pdf', 50, 'application/pdf')
            ->store('subscription-proofs/'.$storeA->id, 'local');
        $aOldPending = $insertPayment($storeA->id, $merchantA->id, 'pending', 'INV-A-001');
        $aSubmitted = $insertPayment($storeA->id, $merchantA->id, 'submitted', 'INV-A-002', [
            'proof_disk' => 'local',
            'proof_path' => $proofA,
            'submitted_at' => now()->subHours(2),
        ]);
        $aNewPending = $insertPayment($storeA->id, $merchantA->id, 'pending', 'INV-A-003');

        $proofB1 = UploadedFile::fake()->create('proof-b1.pdf', 50, 'application/pdf')
            ->store('subscription-proofs/'.$storeB->id, 'local');
        $proofB2 = UploadedFile::fake()->create('proof-b2.pdf', 50, 'application/pdf')
            ->store('subscription-proofs/'.$storeB->id, 'local');
        $proofB3 = UploadedFile::fake()->create('proof-b3.pdf', 50, 'application/pdf')
            ->store('subscription-proofs/'.$storeB->id, 'local');
        $sameSubmittedAt = now()->subHour();
        $bOlderTime = $insertPayment($storeB->id, $merchantB->id, 'submitted', 'INV-B-001', [
            'proof_disk' => 'local',
            'proof_path' => $proofB1,
            'submitted_at' => now()->subHours(3),
        ]);
        $bSameTimeLowerId = $insertPayment($storeB->id, $merchantB->id, 'submitted', 'INV-B-002', [
            'proof_disk' => 'local',
            'proof_path' => $proofB2,
            'submitted_at' => $sameSubmittedAt,
        ]);
        $bSameTimeHigherId = $insertPayment($storeB->id, $merchantB->id, 'submitted', 'INV-B-003', [
            'proof_disk' => 'local',
            'proof_path' => $proofB3,
            'submitted_at' => $sameSubmittedAt,
        ]);

        $cOldPending = $insertPayment($storeC->id, $merchantC->id, 'pending', 'INV-C-001');
        $cNewPending = $insertPayment($storeC->id, $merchantC->id, 'pending', 'INV-C-002');

        $dSubmitted = $insertPayment($storeD->id, $merchantD->id, 'submitted', 'INV-D-001', [
            'submitted_at' => now()->subHour(),
        ]);
        $dApproved = $insertPayment($storeD->id, $merchantD->id, 'approved', 'INV-D-002');
        $dRejected = $insertPayment($storeD->id, $merchantD->id, 'rejected', 'INV-D-003');

        $migration->up();

        $this->assertSame('submitted', DB::table('subscription_payments')->where('id', $aSubmitted)->value('status'));
        $this->assertSame('cancelled', DB::table('subscription_payments')->where('id', $aOldPending)->value('status'));
        $this->assertSame('cancelled', DB::table('subscription_payments')->where('id', $aNewPending)->value('status'));
        $this->assertStringContainsString('INV-A-002', (string) DB::table('subscription_payments')->where('id', $aNewPending)->value('rejection_reason'));

        $this->assertSame('cancelled', DB::table('subscription_payments')->where('id', $bOlderTime)->value('status'));
        $this->assertSame('cancelled', DB::table('subscription_payments')->where('id', $bSameTimeLowerId)->value('status'));
        $this->assertSame('submitted', DB::table('subscription_payments')->where('id', $bSameTimeHigherId)->value('status'));
        $this->assertSame($proofB1, DB::table('subscription_payments')->where('id', $bOlderTime)->value('proof_path'));
        $this->assertSame($proofB2, DB::table('subscription_payments')->where('id', $bSameTimeLowerId)->value('proof_path'));
        Storage::disk('local')->assertExists($proofA);
        Storage::disk('local')->assertExists($proofB1);
        Storage::disk('local')->assertExists($proofB2);
        Storage::disk('local')->assertExists($proofB3);

        $this->assertSame('cancelled', DB::table('subscription_payments')->where('id', $cOldPending)->value('status'));
        $this->assertSame('pending', DB::table('subscription_payments')->where('id', $cNewPending)->value('status'));

        $this->assertSame('submitted', DB::table('subscription_payments')->where('id', $dSubmitted)->value('status'));
        $this->assertSame('approved', DB::table('subscription_payments')->where('id', $dApproved)->value('status'));
        $this->assertSame('rejected', DB::table('subscription_payments')->where('id', $dRejected)->value('status'));

        $this->assertSame(
            5,
            DB::table('audit_logs')->where('action', 'subscription.payment_deduplicated')->count()
        );
        $this->assertDatabaseHas('audit_logs', [
            'store_id' => $storeA->id,
            'action' => 'subscription.payment_deduplicated',
            'entity_id' => $aNewPending,
        ]);
        $this->assertDatabaseMissing('audit_logs', [
            'store_id' => $storeD->id,
            'action' => 'subscription.payment_deduplicated',
        ]);
        $auditRow = DB::table('audit_logs')
            ->where('action', 'subscription.payment_deduplicated')
            ->where('entity_id', $bOlderTime)
            ->first();
        $this->assertNotNull($auditRow);
        $this->assertStringNotContainsString('idempotency_key', (string) $auditRow->old_values);
        $this->assertStringNotContainsString('idempotency_key', (string) $auditRow->new_values);

        try {
            $insertPayment($storeA->id, $merchantA->id, 'pending', 'INV-A-CONFLICT');
            $this->fail('Unique constraint uq_store_single_pending_payment must reject a second active invoice.');
        } catch (QueryException) {
            $this->assertTrue(true);
        }
    }

    public function test_migration_is_safe_without_duplicates_and_rollback_preserves_payment_history(): void
    {
        [$store, $merchant] = $this->merchantFixture('mig-clean');
        $migration = require database_path('migrations/2026_12_07_000000_add_subscription_billing_period_prices_and_pending_constraint.php');
        $migration->down();

        $legacyPlanId = DB::table('subscription_plans')->insertGetId([
            'code' => 'legacy-clean',
            'name' => 'Legacy Clean',
            'description' => 'Legacy',
            'billing_period' => 'yearly',
            'price_amount' => 900000,
            'currency' => 'IDR',
            'is_active' => true,
            'sort_order' => 1,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $pendingId = DB::table('subscription_payments')->insertGetId([
            'store_id' => $store->id,
            'plan_id' => $legacyPlanId,
            'amount' => 900000,
            'currency' => 'IDR',
            'billing_period' => 'yearly',
            'status' => 'pending',
            'idempotency_key' => hash('sha256', 'INV-CLEAN-1'),
            'submitted_by_user_id' => $merchant->id,
            'invoice_number' => 'INV-CLEAN-1',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $migration->up();

        $this->assertSame('900000.00', number_format((float) DB::table('subscription_plans')->where('id', $legacyPlanId)->value('price_yearly'), 2, '.', ''));
        $this->assertSame('pending', DB::table('subscription_payments')->where('id', $pendingId)->value('status'));
        $this->assertSame(0, DB::table('audit_logs')->where('action', 'subscription.payment_deduplicated')->count());

        $migration->down();

        $this->assertDatabaseHas('subscription_payments', ['id' => $pendingId, 'status' => 'pending']);

        $migration->up();
    }

    public function test_public_customer_endpoints_allow_past_store_expires_at_and_block_inactive_or_expired_subscription(): void
    {
        [$store, $merchant] = $this->merchantFixture('public-expiry');
        $service = app(SubscriptionService::class);
        $trial = $service->startTrial($store, $merchant);

        $store->update(['expires_at' => now()->subDay()]);
        $publicToken = bin2hex(random_bytes(20));

        DB::table('nfc_cards')->insert([
            'store_id' => $store->id,
            'card_uid' => 'UID-PUB-'.bin2hex(random_bytes(4)),
            'public_token_hash' => hash('sha256', $publicToken),
            'label' => 'Meja 1',
            'type' => 'table',
            'is_active' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        DB::table('queue_sessions')->insert([
            'store_id' => $store->id,
            'session_code' => 'QS-PUB-1',
            'session_date' => now()->toDateString(),
            'last_queue_number' => 0,
            'status' => 'active',
            'opened_at' => now(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $productId = DB::table('products')->insertGetId([
            'store_id' => $store->id,
            'name' => 'Teh Tarik',
            'price' => 15000,
            'is_available' => true,
            'is_active' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->getJson('/api/v1/public/nfc/'.$publicToken)
            ->assertOk()
            ->assertJsonPath('data.store.slug', $store->slug);

        $this->getJson('/api/v1/public/stores/'.$publicToken)
            ->assertOk()
            ->assertJsonPath('data.name', $store->name);

        $this->getJson('/api/v1/public/stores/'.$publicToken.'/queue-status')
            ->assertOk()
            ->assertJsonPath('data.is_session_active', true);

        $this->getJson('/api/v1/public/stores/'.$publicToken.'/products')
            ->assertOk()
            ->assertJsonPath('data.products.0.name', 'Teh Tarik');

        $queueResponse = $this->withHeaders([
            'Idempotency-Key' => (string) Str::uuid(),
        ])->postJson('/api/v1/public/stores/'.$publicToken.'/queues', [
            'customer_name' => 'Pelanggan Expiry',
        ])->assertCreated();

        $queueToken = (string) $queueResponse->json('data.access_token');

        $this->postJson('/api/v1/public/queues/'.$queueToken.'/orders', [
            'items' => [['product_id' => $productId, 'quantity' => 1]],
        ])->assertCreated()
            ->assertJsonPath('data.status', 'pending');

        $store->update(['is_active' => false]);

        $this->getJson('/api/v1/public/nfc/'.$publicToken)->assertNotFound();
        $this->getJson('/api/v1/public/stores/'.$publicToken)->assertNotFound();
        $this->getJson('/api/v1/public/stores/'.$publicToken.'/queue-status')->assertNotFound();
        $this->getJson('/api/v1/public/stores/'.$publicToken.'/products')->assertNotFound();

        $queueTokenTwo = bin2hex(random_bytes(20));
        $sessionId = (int) DB::table('queue_sessions')->where('store_id', $store->id)->value('id');
        DB::table('queues')->insert([
            'store_id' => $store->id,
            'queue_session_id' => $sessionId,
            'queue_number' => 2,
            'formatted_number' => 'A-002',
            'source' => 'nfc',
            'access_token_hash' => hash('sha256', $queueTokenTwo),
            'status' => 'waiting',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->postJson('/api/v1/public/queues/'.$queueTokenTwo.'/orders', [
            'items' => [['product_id' => $productId, 'quantity' => 1]],
        ])->assertStatus(409)
            ->assertJsonPath('error_code', 'STORE_NOT_OPERATIONAL');

        $store->update(['is_active' => true, 'expires_at' => now()->addYear()]);
        $trial->status = 'expired';
        $trial->current_period_end = now()->subDay();
        $trial->save();

        $this->withHeaders([
            'Idempotency-Key' => (string) Str::uuid(),
        ])->postJson('/api/v1/public/stores/'.$publicToken.'/queues', [])
            ->assertStatus(403)
            ->assertJsonPath('error_code', 'SUBSCRIPTION_EXPIRED');

        $this->postJson('/api/v1/public/queues/'.$queueTokenTwo.'/orders', [
            'items' => [['product_id' => $productId, 'quantity' => 1]],
        ])->assertStatus(403)
            ->assertJsonPath('error_code', 'SUBSCRIPTION_EXPIRED');
    }

    public function test_merchant_can_cancel_own_pending_invoice_idempotently_and_create_new_invoice(): void
    {
        [$storeA, $merchantA] = $this->merchantFixture('cancel-a');
        [$storeB, $merchantB] = $this->merchantFixture('cancel-b');
        $service = app(SubscriptionService::class);
        $planA = $this->plan('cancel-plan-a', 100000, 1000000);
        $planB = $this->plan('cancel-plan-b', 200000, 2000000);

        $pending = $service->createPaymentRequest($storeA, $planA, 'monthly', $merchantA, 'cancel-idem-1');

        $this->merchantRequest($merchantB)
            ->postJson('/api/v1/merchant/subscription/payments/'.$pending->id.'/cancel')
            ->assertForbidden();
        $this->assertSame('pending', $pending->fresh()->status);

        $this->merchantRequest($merchantA)
            ->postJson('/api/v1/merchant/subscription/payments/'.$pending->id.'/cancel')
            ->assertOk()
            ->assertJsonPath('data.status', 'cancelled');

        $this->assertDatabaseHas('subscription_payments', [
            'id' => $pending->id,
            'store_id' => $storeA->id,
            'status' => 'cancelled',
        ]);
        $cancelLogs = DB::table('audit_logs')
            ->where('store_id', $storeA->id)
            ->where('action', 'subscription.payment_cancelled')
            ->where('entity_id', $storeA->id)
            ->get();
        $this->assertCount(1, $cancelLogs);
        $this->assertSame($pending->id, json_decode((string) $cancelLogs[0]->new_values, true)['payment_id'] ?? null);

        $this->merchantRequest($merchantA)
            ->postJson('/api/v1/merchant/subscription/payments/'.$pending->id.'/cancel')
            ->assertOk()
            ->assertJsonPath('data.status', 'cancelled');
        $this->assertSame(1, DB::table('audit_logs')->where('store_id', $storeA->id)->where('action', 'subscription.payment_cancelled')->where('entity_id', $storeA->id)->count());

        $replacement = $service->createPaymentRequest($storeA->fresh(), $planB, 'yearly', $merchantA, 'cancel-idem-2');
        $this->assertSame('pending', $replacement->status);
        $this->assertNotSame($pending->id, $replacement->id);
    }

    public function test_merchant_cannot_cancel_submitted_approved_or_rejected_invoice_and_admin_can_reject_pending_or_submitted(): void
    {
        [$store, $merchant] = $this->merchantFixture('cancel-guard');
        $admin = $this->superAdminFixture();
        $service = app(SubscriptionService::class);
        $plan = $this->plan('cancel-guard-plan', 100000, 1000000);

        $pending = $service->createPaymentRequest($store, $plan, 'monthly', $merchant, 'guard-1');
        $submitted = $this->submitProof($service, $pending, $merchant, 'guard-proof.pdf');

        $this->merchantRequest($merchant)
            ->postJson('/api/v1/merchant/subscription/payments/'.$submitted->id.'/cancel')
            ->assertUnprocessable();
        $this->assertSame('submitted', $submitted->fresh()->status);
        Storage::disk('local')->assertExists($submitted->proof_path);

        $approved = $service->approvePayment($submitted, $admin);
        $this->merchantRequest($merchant)
            ->postJson('/api/v1/merchant/subscription/payments/'.$approved->id.'/cancel')
            ->assertUnprocessable();

        $pendingForAdminReject = $service->createPaymentRequest($store->fresh(), $plan, 'monthly', $merchant, 'guard-2');
        $this->adminRequest($admin)
            ->postJson('/api/v1/admin/subscription-payments/'.$pendingForAdminReject->id.'/reject', [
                'reason' => 'Ditolak admin sebelum bukti diunggah.',
            ])
            ->assertOk()
            ->assertJsonPath('data.status', 'rejected');

        $this->merchantRequest($merchant)
            ->postJson('/api/v1/merchant/subscription/payments/'.$pendingForAdminReject->id.'/cancel')
            ->assertUnprocessable();

        $cancelled = $service->createPaymentRequest($store->fresh(), $plan, 'monthly', $merchant, 'guard-3');
        $service->cancelPayment($cancelled, $merchant);
        $this->adminRequest($admin)
            ->postJson('/api/v1/admin/subscription-payments/'.$cancelled->id.'/reject', [
                'reason' => 'Tidak boleh menimpa cancelled.',
            ])
            ->assertUnprocessable();
    }

    public function test_admin_subscriptions_index_exposes_billing_period_from_approved_payment_relation(): void
    {
        [$store, $merchant] = $this->merchantFixture('admin-sub-index');
        $admin = $this->superAdminFixture();
        $service = app(SubscriptionService::class);
        $plan = $this->plan('index-plan', 100000, 1000000);

        $service->startTrial($store, $merchant);
        $payment = $service->createPaymentRequest($store->fresh(), $plan, 'yearly', $merchant, 'index-yearly');
        $service->approvePayment($this->submitProof($service, $payment, $merchant), $admin);

        $response = $this->adminRequest($admin)
            ->getJson('/api/v1/admin/subscriptions?store_id='.$store->id)
            ->assertOk();

        $rows = $response->json('data');
        $this->assertCount(2, $rows);
        $this->assertSame('yearly', $rows[0]['payments'][0]['billing_period']);
        $this->assertArrayNotHasKey('billing_period', $rows[0]);
        $this->assertSame([], $rows[1]['payments']);
    }

    public function test_start_trial_does_not_return_stale_trial_or_revive_expired_subscription(): void
    {
        [$store, $merchant] = $this->merchantFixture('stale-trial');
        $admin = $this->superAdminFixture();
        $service = app(SubscriptionService::class);

        $trial = $service->startTrial($store, $merchant);
        $this->assertSame($trial->id, $service->startTrial($store->fresh(), $admin)->id);

        $trial->current_period_end = now()->subMinute();
        $trial->trial_ends_at = now()->subMinute();
        $trial->save();

        $this->assertFalse($service->canOperate($store->fresh()));

        try {
            $service->startTrial($store->fresh(), $admin);
            $this->fail('Stale trial must not be returned when current_period_end has passed.');
        } catch (ValidationException) {
            $this->assertSame('trialing', $trial->fresh()->status);
            $this->assertFalse($service->canOperate($store->fresh()));
        }

        $this->artisan('subscription:process-expirations')->assertSuccessful();
        $this->assertSame('expired', $trial->fresh()->status);
        $this->assertDatabaseHas('audit_logs', [
            'store_id' => $store->id,
            'action' => 'subscription.expired',
            'entity_id' => $trial->id,
        ]);

        $this->expectException(ValidationException::class);
        $service->startTrial($store->fresh(), $admin);
    }

    public function test_super_admin_can_grant_manual_trial_when_previous_active_subscription_is_stale_and_trial_unused(): void
    {
        [$store, $merchant] = $this->merchantFixture('stale-active-admin-trial');
        $admin = $this->superAdminFixture();
        $service = app(SubscriptionService::class);
        $plan = $this->plan('stale-active-plan', 100000, 1000000);

        $payment = $service->createPaymentRequest($store, $plan, 'monthly', $merchant, 'stale-active-pay');
        $approved = $service->approvePayment($this->submitProof($service, $payment, $merchant), $admin);
        $staleActive = $approved->subscription;
        $staleActive->current_period_end = now()->subMinute();
        $staleActive->save();

        $this->assertNull($store->fresh()->trial_used_at);
        $this->assertFalse($service->canOperate($store->fresh()));

        try {
            $service->startTrial($store->fresh(), $merchant);
            $this->fail('Non-admin must not start trial over an existing stale subscription.');
        } catch (ValidationException) {
            $this->assertSame('active', $staleActive->fresh()->status);
        }

        $this->adminRequest($admin)
            ->postJson('/api/v1/admin/stores/'.$store->id.'/trial')
            ->assertOk()
            ->assertJsonPath('data.status', 'trialing');

        $staleActive->refresh();
        $this->assertSame('expired', $staleActive->status);
        $this->assertNull($staleActive->is_current);
        $this->assertNotNull($store->fresh()->trial_used_at);
        $this->assertTrue($service->canOperate($store->fresh()));
    }

    public function test_broadcast_channel_auth_allows_past_store_expires_at_and_blocks_inactive_store(): void
    {
        config([
            'broadcasting.default' => 'pusher',
            'broadcasting.connections.pusher.key' => 'tapzy-test-key',
            'broadcasting.connections.pusher.secret' => 'tapzy-test-secret',
            'broadcasting.connections.pusher.app_id' => 'tapzy-test-app',
        ]);
        require base_path('routes/channels.php');

        [$store, $merchant] = $this->merchantFixture('broadcast-expiry');
        $store->update(['expires_at' => now()->subMinute()]);

        $this->merchantRequest($merchant)
            ->postJson('/broadcasting/auth', [
                'socket_id' => '1234.5678',
                'channel_name' => 'private-stores.'.$store->id.'.queues',
            ])
            ->assertOk()
            ->assertJsonStructure(['auth']);

        $store->update(['is_active' => false]);

        $this->merchantRequest($merchant)
            ->postJson('/broadcasting/auth', [
                'socket_id' => '1234.5678',
                'channel_name' => 'private-stores.'.$store->id.'.queues',
            ])
            ->assertForbidden();
    }

    private function plan(string $code, float $monthly, float $yearly): SubscriptionPlan
    {
        return SubscriptionPlan::create([
            'code' => $code,
            'name' => strtoupper($code),
            'description' => 'Test plan',
            'billing_period' => 'monthly',
            'price_amount' => $monthly,
            'price_monthly' => $monthly,
            'price_yearly' => $yearly,
            'currency' => 'IDR',
            'is_active' => true,
            'sort_order' => 1,
        ]);
    }

    private function submitProof(SubscriptionService $service, SubscriptionPayment $payment, User $merchant, string $filename = 'proof.pdf'): SubscriptionPayment
    {
        $path = UploadedFile::fake()->create($filename, 100, 'application/pdf')
            ->store('subscription-proofs/'.$payment->store_id, 'local');

        return $service->submitProof($payment, 'local', $path, $merchant);
    }

    /** @return array{0: Store, 1: User} */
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
            'username' => 'm-'.substr(hash('sha256', $suffix.random_bytes(4)), 0, 16),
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
        $admin->session_generation = 1;
        $admin->save();

        return $admin;
    }

    private function merchantRequest(User $merchant): static
    {
        Auth::forgetGuards();

        return $this->withHeaders([
            'Origin' => 'http://localhost:3000',
            'Referer' => 'http://localhost:3000/',
        ])->withSession([
            'auth_session_generation' => (int) $merchant->session_generation,
            'password_hash_web' => $merchant->getAuthPassword(),
        ])->actingAs($merchant, 'web');
    }

    private function adminRequest(User $admin): static
    {
        Auth::forgetGuards();

        return $this->withHeaders([
            'Origin' => 'http://localhost:3000',
            'Referer' => 'http://localhost:3000/',
        ])->withSession([
            'auth_session_generation' => (int) $admin->session_generation,
            'password_hash_web' => $admin->getAuthPassword(),
        ])->actingAs($admin, 'web');
    }
}
