<?php

namespace Tests\Feature\Merchant;

use App\Models\NfcCard;
use App\Models\User;
use App\Services\Merchant\MerchantNfcActivationService;
use App\Services\NfcCard\NfcCardManagementService;
use App\Services\Store\StoreManagementService;
use App\Services\Subscription\SubscriptionService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\ValidationException;
use Mockery;
use Tests\TestCase;

class MerchantNfcActivationTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config(['services.tapzy.merchant_activation_pepper' => 'test-merchant-activation-pepper-32-bytes-minimum']);
    }

    public function test_pending_merchant_can_activate_from_an_inactive_nfc_card_when_store_expiry_has_passed(): void
    {
        $admin = User::factory()->superAdmin()->create(['password' => Hash::make('correct-password')]);
        $store = app(StoreManagementService::class)->create([
            'name' => 'Toko Pending',
            'expires_at' => now()->addYear(),
        ], $admin);
        $issued = app(NfcCardManagementService::class)->create($store, [
            'card_uid' => 'UID-ACT-001',
            'label' => 'Kartu Utama',
            'type' => 'table',
        ], $admin);
        $this->assertStringContainsString($store->store_code, $issued['qr_code']['svg']);
        $this->assertNotEmpty($issued['activation_code']);
        $this->assertDatabaseHas('merchant_activation_codes', [
            'nfc_card_id' => $issued['card']->id,
            'status' => 'active',
            'code_digest' => hash_hmac('sha256', str_replace('-', '', $issued['activation_code']), 'test-merchant-activation-pepper-32-bytes-minimum'),
        ]);
        $this->assertDatabaseMissing('merchant_activation_codes', [
            'nfc_card_id' => $issued['card']->id,
            'code_digest' => $issued['activation_code'],
        ]);
        $activationAudit = DB::table('audit_logs')
            ->where('action', 'merchant.activation_code_issued')
            ->first();
        $this->assertNotNull($activationAudit);
        $this->assertStringNotContainsString($issued['activation_code'], (string) $activationAudit->new_values);

        $this->getJson('/api/v1/public/stores/'.$issued['public_token'])
            ->assertOk()
            ->assertJsonMissingPath('data.activation_code');

        $this->postJson('/api/v1/merchant/activation/'.$issued['public_token'], [
            'name' => 'Merchant Tanpa Kode',
            'username' => 'merchanttanpakode',
            'store_name' => 'Toko Klaim',
            'password' => 'password-baru-123',
            'password_confirmation' => 'password-baru-123',
        ])->assertUnprocessable()->assertJsonValidationErrors('activation_code');

        $store->expires_at = now()->subMinute();
        $store->save();

        $response = $this->postJson('/api/v1/merchant/activation/'.$issued['public_token'], [
            'activation_code' => $issued['activation_code'],
            'name' => 'Merchant Aktif',
            'username' => 'merchantaktif',
            'store_name' => 'Toko Aktif',
            'store_phone' => '08123456789',
            'store_address' => 'Jalan Aktivasi 1',
            'password' => 'password-baru-123',
            'password_confirmation' => 'password-baru-123',
        ]);

        $response->assertOk()
            ->assertJsonPath('data.role', 'merchant')
            ->assertJsonMissingPath('data.password')
            ->assertJsonMissingPath('data.public_token');
        $this->assertAuthenticated('web');
        $this->assertDatabaseHas('users', [
            'id' => $store->users()->firstOrFail()->id,
            'username' => 'merchantaktif',
            'activation_status' => 'active',
        ]);
        $this->assertDatabaseHas('nfc_cards', [
            'id' => $issued['card']->id,
            'is_active' => 1,
        ]);
        $this->assertTrue(Hash::check('password-baru-123', User::query()->where('username', 'merchantaktif')->firstOrFail()->password));
        $this->assertDatabaseHas('stores', ['id' => $store->id, 'name' => 'Toko Aktif']);
        $this->assertDatabaseHas('store_subscriptions', [
            'store_id' => $store->id,
            'status' => 'trialing',
            'is_current' => 1,
        ]);
        $merchantRequest = fn () => $this->withHeaders([
            'Origin' => 'http://localhost:3000',
            'Referer' => 'http://localhost:3000/',
        ]);
        $merchantRequest()->getJson('/api/v1/merchant/dashboard')->assertOk();
        $merchantRequest()->postJson('/api/v1/merchant/queue-session')->assertOk();
        $merchantRequest()->postJson('/api/v1/merchant/queues/manual', [
            'customer_name' => 'Pelanggan Aktivasi',
        ], ['Idempotency-Key' => '00000000-0000-4000-8000-000000000002'])
            ->assertCreated();
        $this->getJson('/api/v1/public/stores/'.$issued['public_token'])
            ->assertOk()
            ->assertJsonPath('data.card_active', true)
            ->assertJsonPath('data.merchant_activation_available', false);
    }

    public function test_expired_active_store_can_receive_nfc_card_but_inactive_store_cannot(): void
    {
        $admin = User::factory()->superAdmin()->create();
        $expiredActiveStore = app(StoreManagementService::class)->create([
            'name' => 'Toko Aktif Expired',
            'expires_at' => now()->addYear(),
        ], $admin);
        $expiredActiveStore->expires_at = now()->subMinute();
        $expiredActiveStore->save();

        $issued = app(NfcCardManagementService::class)->create($expiredActiveStore, [
            'card_uid' => 'UID-EXPIRED-ACTIVE',
            'label' => 'Kartu Expired Aktif',
            'type' => 'table',
        ], $admin);

        $this->assertSame($expiredActiveStore->id, $issued['card']->store_id);
        $this->assertNotEmpty($issued['activation_code']);

        $inactiveStore = app(StoreManagementService::class)->create([
            'name' => 'Toko Nonaktif',
            'is_active' => false,
            'expires_at' => now()->addYear(),
        ], $admin);

        try {
            app(NfcCardManagementService::class)->create($inactiveStore, [
                'card_uid' => 'UID-INACTIVE-STORE',
                'label' => 'Kartu Toko Nonaktif',
                'type' => 'table',
            ], $admin);
            $this->fail('An administratively inactive store must not receive a new NFC card.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('store_id', $exception->errors());
        }

        $this->assertDatabaseMissing('nfc_cards', ['card_uid' => 'UID-INACTIVE-STORE']);

        $archivedStore = app(StoreManagementService::class)->create([
            'name' => 'Toko Arsip',
            'expires_at' => now()->addYear(),
        ], $admin);
        $archivedStore->delete();

        try {
            app(NfcCardManagementService::class)->create($archivedStore, [
                'card_uid' => 'UID-ARCHIVED-STORE',
                'label' => 'Kartu Toko Arsip',
                'type' => 'table',
            ], $admin);
            $this->fail('A soft-deleted store must not receive an NFC card.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('store_id', $exception->errors());
        }

        $this->assertDatabaseMissing('nfc_cards', ['card_uid' => 'UID-ARCHIVED-STORE']);
    }

    public function test_store_inactive_or_soft_deleted_still_rejects_merchant_activation(): void
    {
        $admin = User::factory()->superAdmin()->create();
        $inactiveStore = app(StoreManagementService::class)->create([
            'name' => 'Toko Dinonaktifkan Setelah Kartu',
            'expires_at' => now()->addYear(),
        ], $admin);
        $inactiveIssued = app(NfcCardManagementService::class)->create($inactiveStore, [
            'card_uid' => 'UID-STORE-DEACTIVATED',
            'label' => 'Kartu Store Deactivated',
            'type' => 'table',
        ], $admin);
        $inactiveStore->is_active = false;
        $inactiveStore->save();

        $this->postJson('/api/v1/merchant/activation/'.$inactiveIssued['public_token'], [
            'activation_code' => $inactiveIssued['activation_code'],
            'name' => 'Merchant Inactive Store',
            'username' => 'merchantinactivestore',
            'store_name' => 'Tidak Diaktivasi',
            'password' => 'password-baru-123',
            'password_confirmation' => 'password-baru-123',
        ])->assertUnprocessable()->assertJsonValidationErrors('token');

        $archivedStore = app(StoreManagementService::class)->create([
            'name' => 'Toko Diarsipkan Setelah Kartu',
            'expires_at' => now()->addYear(),
        ], $admin);
        $archivedIssued = app(NfcCardManagementService::class)->create($archivedStore, [
            'card_uid' => 'UID-STORE-ARCHIVED',
            'label' => 'Kartu Store Archived',
            'type' => 'table',
        ], $admin);
        $archivedStore->delete();

        $this->postJson('/api/v1/merchant/activation/'.$archivedIssued['public_token'], [
            'activation_code' => $archivedIssued['activation_code'],
            'name' => 'Merchant Archived Store',
            'username' => 'merchantarchivedstore',
            'store_name' => 'Tidak Diaktivasi',
            'password' => 'password-baru-123',
            'password_confirmation' => 'password-baru-123',
        ])->assertUnprocessable()->assertJsonValidationErrors('token');

        $this->assertDatabaseHas('users', [
            'id' => $inactiveStore->users()->withTrashed()->where('is_primary', true)->value('id'),
            'activation_status' => 'pending_activation',
        ]);
        $this->assertDatabaseHas('merchant_activation_codes', ['nfc_card_id' => $inactiveIssued['card']->id, 'status' => 'active']);
        $this->assertDatabaseHas('merchant_activation_codes', ['nfc_card_id' => $archivedIssued['card']->id, 'status' => 'active']);
    }

    public function test_activation_token_cannot_be_reused_and_inactive_card_cannot_create_customer_queue(): void
    {
        $admin = User::factory()->superAdmin()->create();
        $store = app(StoreManagementService::class)->create([
            'name' => 'Toko Pending',
            'expires_at' => now()->addYear(),
        ], $admin);
        $issued = app(NfcCardManagementService::class)->create($store, [
            'card_uid' => 'UID-ACT-002',
            'label' => 'Kartu Utama',
            'type' => 'table',
        ], $admin);

        $this->getJson('/api/v1/public/stores/'.$issued['public_token'])
            ->assertOk()
            ->assertJsonPath('data.merchant_activation_available', true)
            ->assertJsonPath('data.card_active', false);

        $this->postJson('/api/v1/public/stores/'.$issued['public_token'].'/queues', [
            'source' => 'nfc',
        ], ['Idempotency-Key' => '00000000-0000-4000-8000-000000000001'])
            ->assertNotFound();

        $payload = [
            'activation_code' => $issued['activation_code'],
            'name' => 'Merchant Aktif',
            'username' => 'merchantaktif2',
            'store_name' => 'Toko Aktif',
            'password' => 'password-baru-123',
            'password_confirmation' => 'password-baru-123',
        ];

        $this->postJson('/api/v1/merchant/activation/'.$issued['public_token'], $payload)->assertOk();
        $this->postJson('/api/v1/merchant/activation/'.$issued['public_token'], $payload)->assertStatus(422);
        $this->assertSame(1, NfcCard::withoutGlobalScopes()->where('id', $issued['card']->id)->where('is_active', true)->count());
        $this->assertSame(1, DB::table('store_subscriptions')->where('store_id', $store->id)->count());
    }

    public function test_wrong_and_expired_activation_codes_are_rejected(): void
    {
        $admin = User::factory()->superAdmin()->create();
        $store = app(StoreManagementService::class)->create([
            'name' => 'Toko Kode Kedaluwarsa',
            'expires_at' => now()->addYear(),
        ], $admin);
        $issued = app(NfcCardManagementService::class)->create($store, [
            'card_uid' => 'UID-ACT-EXPIRED',
            'label' => 'Kartu Kode',
            'type' => 'table',
        ], $admin);

        $payload = [
            'activation_code' => 'AAAA-BBBB-CCCC-DDDD-EEEE-FFFF',
            'name' => 'Merchant Kode',
            'username' => 'merchantkode',
            'store_name' => 'Toko Kode',
            'password' => 'password-baru-123',
            'password_confirmation' => 'password-baru-123',
        ];
        $this->postJson('/api/v1/merchant/activation/'.$issued['public_token'], $payload)
            ->assertUnprocessable()
            ->assertJsonValidationErrors('activation_code');

        DB::table('merchant_activation_codes')->where('nfc_card_id', $issued['card']->id)->update([
            'expires_at' => now()->subMinute(),
        ]);
        $payload['activation_code'] = $issued['activation_code'];

        $this->postJson('/api/v1/merchant/activation/'.$issued['public_token'], $payload)
            ->assertUnprocessable()
            ->assertJsonValidationErrors('activation_code');

        $this->assertDatabaseHas('nfc_cards', ['id' => $issued['card']->id, 'is_active' => 0]);
    }

    public function test_reissued_activation_code_revokes_old_code_and_only_new_code_can_activate(): void
    {
        $admin = User::factory()->superAdmin()->create();
        $store = app(StoreManagementService::class)->create([
            'name' => 'Toko Reissue',
            'expires_at' => now()->addYear(),
        ], $admin);
        $issued = app(NfcCardManagementService::class)->create($store, [
            'card_uid' => 'UID-ACT-REISSUE',
            'label' => 'Kartu Reissue',
            'type' => 'table',
        ], $admin);
        $replacement = app(NfcCardManagementService::class)->reissueActivationCode($issued['card'], $admin);

        $this->assertNotSame($issued['activation_code'], $replacement['activation_code']);
        $this->assertDatabaseHas('merchant_activation_codes', [
            'nfc_card_id' => $issued['card']->id,
            'code_digest' => hash_hmac('sha256', str_replace('-', '', $issued['activation_code']), 'test-merchant-activation-pepper-32-bytes-minimum'),
            'status' => 'revoked',
        ]);

        $payload = [
            'activation_code' => $issued['activation_code'],
            'name' => 'Merchant Reissue',
            'username' => 'merchantreissue',
            'store_name' => 'Toko Reissue Aktif',
            'password' => 'password-baru-123',
            'password_confirmation' => 'password-baru-123',
        ];
        $this->postJson('/api/v1/merchant/activation/'.$issued['public_token'], $payload)
            ->assertUnprocessable()
            ->assertJsonValidationErrors('activation_code');

        $payload['activation_code'] = $replacement['activation_code'];
        $this->postJson('/api/v1/merchant/activation/'.$issued['public_token'], $payload)->assertOk();
        $this->assertDatabaseHas('merchant_activation_codes', [
            'nfc_card_id' => $issued['card']->id,
            'code_digest' => hash_hmac('sha256', str_replace('-', '', $replacement['activation_code']), 'test-merchant-activation-pepper-32-bytes-minimum'),
            'status' => 'used',
        ]);
    }

    public function test_super_admin_can_reissue_a_pending_cards_activation_code_via_admin_route(): void
    {
        $admin = User::factory()->superAdmin()->create(['password' => Hash::make('correct-password')]);
        $store = app(StoreManagementService::class)->create([
            'name' => 'Toko Admin Reissue',
            'expires_at' => now()->addYear(),
        ], $admin);
        $issued = app(NfcCardManagementService::class)->create($store, [
            'card_uid' => 'UID-ACT-ADMIN-REISSUE',
            'label' => 'Kartu Admin Reissue',
            'type' => 'table',
        ], $admin);

        RateLimiter::clear('auth-login:'.$admin->email.':127.0.0.1');
        $headers = ['Origin' => 'http://localhost:3000', 'Referer' => 'http://localhost:3000/'];
        $this->withHeaders($headers)->postJson('/api/v1/auth/login', [
            'email' => $admin->email,
            'password' => 'correct-password',
        ])->assertOk();
        $response = $this->withHeaders($headers)->postJson('/api/v1/admin/nfc-cards/'.$issued['card']->id.'/activation-code');

        $response->assertOk()
            ->assertJsonStructure(['data' => ['activation_code', 'expires_at']])
            ->assertJsonMissingPath('data.code_digest');
        $this->assertNotSame($issued['activation_code'], $response->json('data.activation_code'));
        $this->assertDatabaseHas('merchant_activation_codes', [
            'nfc_card_id' => $issued['card']->id,
            'status' => 'revoked',
            'code_digest' => hash_hmac('sha256', str_replace('-', '', $issued['activation_code']), 'test-merchant-activation-pepper-32-bytes-minimum'),
        ]);
    }

    public function test_merchant_activation_code_attempts_are_rate_limited(): void
    {
        $admin = User::factory()->superAdmin()->create();
        $store = app(StoreManagementService::class)->create([
            'name' => 'Toko Rate Limit',
            'expires_at' => now()->addYear(),
        ], $admin);
        $issued = app(NfcCardManagementService::class)->create($store, [
            'card_uid' => 'UID-ACT-RATE',
            'label' => 'Kartu Rate',
            'type' => 'table',
        ], $admin);

        $payload = [
            'activation_code' => 'AAAA-BBBB-CCCC-DDDD-EEEE-FFFF',
            'name' => 'Merchant Rate',
            'username' => 'merchantrate',
            'store_name' => 'Toko Rate',
            'password' => 'password-baru-123',
            'password_confirmation' => 'password-baru-123',
        ];

        for ($attempt = 0; $attempt < 5; $attempt++) {
            $this->postJson('/api/v1/merchant/activation/'.$issued['public_token'], $payload)
                ->assertUnprocessable();
        }

        $this->postJson('/api/v1/merchant/activation/'.$issued['public_token'], $payload)
            ->assertTooManyRequests();
    }

    public function test_merchant_session_cannot_cross_store_boundary(): void
    {
        $admin = User::factory()->superAdmin()->create();
        $storeA = app(StoreManagementService::class)->create(['name' => 'Toko A', 'expires_at' => now()->addYear()], $admin);
        $storeB = app(StoreManagementService::class)->create(['name' => 'Toko B', 'expires_at' => now()->addYear()], $admin);
        $merchantA = $storeA->users()->where('is_primary', true)->firstOrFail();
        $merchantA->forceFill(['activation_status' => 'active', 'activated_at' => now()])->save();

        $this->withSession(['auth_session_generation' => $merchantA->session_generation])
            ->withHeaders(['Origin' => 'http://localhost:3000', 'Referer' => 'http://localhost:3000/'])
            ->actingAs($merchantA, 'web')
            ->getJson('/api/v1/merchant/profile')
            ->assertOk()
            ->assertJsonPath('data.name', 'Toko A')
            ->assertJsonMissing(['name' => $storeB->name]);
    }

    public function test_activation_rolls_back_when_trial_creation_fails(): void
    {
        $admin = User::factory()->superAdmin()->create();
        $store = app(StoreManagementService::class)->create([
            'name' => 'Toko Rollback',
            'expires_at' => now()->addYear(),
        ], $admin);
        $issued = app(NfcCardManagementService::class)->create($store, [
            'card_uid' => 'UID-ACT-ROLLBACK',
            'label' => 'Kartu Rollback',
            'type' => 'table',
        ], $admin);

        $subscriptions = Mockery::mock(SubscriptionService::class);
        $subscriptions->shouldReceive('startTrial')->once()->andThrow(new \RuntimeException('trial failure'));
        $this->app->instance(SubscriptionService::class, $subscriptions);

        try {
            app(MerchantNfcActivationService::class)->activate($issued['public_token'], $issued['activation_code'], [
                'name' => 'Merchant Rollback',
                'username' => 'merchantrollback',
                'store_name' => 'Toko Rollback Aktif',
                'password' => 'password-baru-123',
            ]);
            $this->fail('Activation must fail when trial creation fails.');
        } catch (\RuntimeException $exception) {
            $this->assertSame('trial failure', $exception->getMessage());
        }

        $this->assertDatabaseHas('users', [
            'id' => $store->users()->firstOrFail()->id,
            'activation_status' => 'pending_activation',
            'username' => 'admin',
        ]);
        $this->assertDatabaseHas('nfc_cards', ['id' => $issued['card']->id, 'is_active' => 0]);
        $this->assertDatabaseHas('stores', ['id' => $store->id, 'name' => 'Toko Rollback']);
        $this->assertDatabaseHas('merchant_activation_codes', [
            'nfc_card_id' => $issued['card']->id,
            'status' => 'active',
            'used_at' => null,
        ]);
        $this->assertDatabaseCount('store_subscriptions', 0);
    }
}
