<?php

namespace Tests\Feature;

use App\Models\MerchantNotification;
use App\Models\Store;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class AdminPlatformManagementTest extends TestCase
{
    use RefreshDatabase;

    public function test_super_admin_username_and_merchant_store_code_login_are_supported(): void
    {
        $store = $this->store('username-login');
        $admin = User::factory()->superAdmin()->create(['username' => 'platform_admin', 'password' => 'password']);
        $merchant = User::factory()->merchant($store)->create(['username' => 'shop_manager', 'password' => 'password']);

        $this->withSpaOrigin()->postJson('/api/v1/auth/login', ['username' => $admin->username, 'password' => 'password'])->assertOk()->assertJsonPath('data.username', 'platform_admin');
        auth()->logout();
        $this->withSpaOrigin()->postJson('/api/v1/auth/login', [
            'store_code' => $store->store_code,
            'username' => $merchant->username,
            'password' => 'password',
        ])->assertOk()->assertJsonPath('data.username', 'shop_manager');
        auth()->logout();
        $this->withSpaOrigin()->postJson('/api/v1/auth/login', ['email' => $merchant->email, 'password' => 'password'])->assertUnprocessable();
        auth()->logout();
        $this->withSpaOrigin()->postJson('/api/v1/auth/login', ['username' => 'missing_user', 'password' => 'password'])->assertUnprocessable();
    }

    public function test_new_merchant_is_not_implicitly_primary_and_email_is_not_returned_with_password(): void
    {
        $store = $this->store('merchant-create');
        $admin = User::factory()->superAdmin()->create();
        $response = $this->adminRequest($admin)->postJson('/api/v1/admin/merchants', [
            'name' => 'Primary Merchant', 'username' => 'primary_shop', 'email' => 'primary@example.test',
            'password' => 'Long-Test-Password-123', 'password_confirmation' => 'Long-Test-Password-123',
            'store_id' => $store->id,
        ]);
        $response->assertCreated()->assertJsonPath('data.is_primary', false)->assertJsonMissingPath('data.password');

        $merchant = User::query()->findOrFail($response->json('data.id'));
        self::assertSame('merchant', $merchant->role);
        self::assertSame($store->id, (int) $merchant->store_id);
        self::assertFalse($merchant->is_primary);
        self::assertTrue(Hash::check('Long-Test-Password-123', $merchant->password));
    }

    public function test_super_admin_merchant_creation_cannot_select_role_or_activation_lifecycle(): void
    {
        $store = $this->store('merchant-create-protected-fields');
        $admin = User::factory()->superAdmin()->create();

        $this->adminRequest($admin)->postJson('/api/v1/admin/merchants', [
            'name' => 'Protected Merchant',
            'username' => 'protected_merchant',
            'email' => 'protected-merchant@example.test',
            'password' => 'Long-Test-Password-123',
            'password_confirmation' => 'Long-Test-Password-123',
            'store_id' => $store->id,
            'role' => 'super_admin',
            'is_primary' => true,
            'activation_status' => 'active',
            'activated_at' => now()->toISOString(),
            'activation_expires_at' => now()->addYear()->toISOString(),
        ])->assertUnprocessable()->assertJsonValidationErrors([
            'role', 'activation_status', 'activated_at', 'activation_expires_at',
        ]);

        $this->assertDatabaseMissing('users', ['email' => 'protected-merchant@example.test']);
    }

    public function test_super_admin_can_manually_assign_and_unassign_primary_merchant(): void
    {
        $store = $this->store('manual-primary');
        $admin = User::factory()->superAdmin()->create();
        $merchant = User::factory()->merchant($store)->primary(false)->create();

        $this->adminRequest($admin)->patchJson("/api/v1/admin/merchants/{$merchant->id}/primary")
            ->assertOk()->assertJsonPath('data.is_primary', true);
        $this->assertDatabaseHas('users', ['id' => $merchant->id, 'is_primary' => true]);

        $this->adminRequest($admin)->patchJson("/api/v1/admin/merchants/{$merchant->id}", ['is_primary' => false])
            ->assertOk()->assertJsonPath('data.is_primary', false);
        $this->assertDatabaseHas('users', ['id' => $merchant->id, 'is_primary' => false]);
        $this->assertDatabaseHas('audit_logs', ['entity_id' => $merchant->id, 'action' => 'merchant.primary_changed']);
    }

    public function test_primary_merchant_changes_are_audited_for_both_accounts(): void
    {
        $store = $this->store('primary-audit');
        $admin = User::factory()->superAdmin()->create();
        $first = $this->adminRequest($admin)->postJson('/api/v1/admin/merchants', [
            'name' => 'First Merchant', 'username' => 'first_primary', 'email' => 'first-primary@example.test',
            'password' => 'Long-Test-Password-123', 'password_confirmation' => 'Long-Test-Password-123',
            'store_id' => $store->id, 'is_primary' => true,
        ])->assertCreated()->json('data.id');
        $second = $this->adminRequest($admin)->postJson('/api/v1/admin/merchants', [
            'name' => 'Second Merchant', 'username' => 'second_primary', 'email' => 'second-primary@example.test',
            'password' => 'Long-Test-Password-123', 'password_confirmation' => 'Long-Test-Password-123',
            'store_id' => $store->id,
        ])->assertCreated()->json('data.id');

        $this->adminRequest($admin)->patchJson("/api/v1/admin/merchants/{$second}/primary")->assertOk();

        $this->assertDatabaseHas('users', ['id' => $first, 'is_primary' => false]);
        $this->assertDatabaseHas('users', ['id' => $second, 'is_primary' => true]);
        $this->assertDatabaseHas('audit_logs', ['entity_id' => $first, 'action' => 'merchant.primary_changed']);
        $this->assertDatabaseHas('audit_logs', ['entity_id' => $second, 'action' => 'merchant.primary_changed']);
        self::assertSame(1, User::query()->where('store_id', $store->id)->where('is_primary', true)->count());
    }

    public function test_primary_deletion_does_not_automatically_promote_another_merchant(): void
    {
        $store = $this->store('merchant-delete');
        $admin = User::factory()->superAdmin()->create();
        $primary = User::factory()->merchant($store)->primary()->create();
        $fallback = User::factory()->merchant($store)->primary(false)->create();

        $this->adminRequest($admin)->deleteJson("/api/v1/admin/merchants/{$primary->id}")->assertNoContent();

        $this->assertDatabaseMissing('users', ['id' => $primary->id]);
        $this->assertDatabaseHas('users', ['id' => $fallback->id, 'is_primary' => false]);
        $this->assertDatabaseHas('audit_logs', ['entity_id' => $primary->id, 'action' => 'merchant.force_deleted']);
        $this->assertDatabaseMissing('audit_logs', ['entity_id' => $fallback->id, 'action' => 'merchant.primary_changed']);
    }

    public function test_merchant_can_change_username_and_email_and_password_with_old_password(): void
    {
        $store = $this->store('merchant-account');
        $merchant = User::factory()->merchant($store)->create([
            'username' => 'before_name', 'email' => 'before@example.test', 'password' => 'Old-Test-Password-123',
        ]);

        $this->merchantRequest($merchant)->patchJson('/api/v1/merchant/account', [
            'name' => $merchant->name,
            'username' => 'after_name',
            'email' => 'after@example.test',
            'current_password' => 'Old-Test-Password-123',
            'password' => 'New-Test-Password-456',
            'password_confirmation' => 'New-Test-Password-456',
        ])->assertOk()->assertJsonPath('data.username', 'after_name');

        $merchant->refresh();
        self::assertSame('after@example.test', $merchant->email);
        self::assertTrue(Hash::check('New-Test-Password-456', $merchant->password));
        $this->assertDatabaseHas('users', ['id' => $merchant->id, 'role' => 'merchant', 'store_id' => $store->id]);
    }

    public function test_merchant_credential_validation_rejects_duplicates_and_wrong_old_password(): void
    {
        $store = $this->store('credential-validation');
        $merchant = User::factory()->merchant($store)->create([
            'username' => 'credential_owner', 'email' => 'credential-owner@example.test', 'password' => 'Old-Test-Password-123',
        ]);
        $other = User::factory()->merchant($store)->create([
            'username' => 'other_owner', 'email' => 'other-owner@example.test',
        ]);

        $this->merchantRequest($merchant)->patchJson('/api/v1/merchant/account', [
            'current_password' => 'incorrect-old-password',
            'password' => 'New-Test-Password-456',
            'password_confirmation' => 'New-Test-Password-456',
        ])->assertUnprocessable()->assertJsonValidationErrors('current_password');
        self::assertTrue(Hash::check('Old-Test-Password-123', $merchant->fresh()->password));

        $this->merchantRequest($merchant)->patchJson('/api/v1/merchant/account', [
            'username' => $other->username,
            'email' => $other->email,
        ])->assertUnprocessable()->assertJsonValidationErrors(['username', 'email']);
    }

    public function test_super_admin_password_reset_revokes_the_target_merchant_session_only(): void
    {
        $store = $this->store('password-reset');
        $admin = User::factory()->superAdmin()->create();
        $target = User::factory()->merchant($store)->create(['password' => 'Old-Target-Password-123']);
        $target->refresh();
        $otherStore = $this->store('other-reset');
        $other = User::factory()->merchant($otherStore)->create(['password' => 'Other-Password-123']);
        $previousGeneration = $target->session_generation;

        $this->adminRequest($admin)->postJson("/api/v1/admin/merchants/{$target->id}/reset-password", [
            'password' => 'Reset-Target-Password-456',
            'password_confirmation' => 'Reset-Target-Password-456',
        ])->assertOk()->assertJsonMissingPath('data.password');

        $target->refresh();
        $other->refresh();
        self::assertTrue(Hash::check('Reset-Target-Password-456', $target->password));
        self::assertSame($previousGeneration + 1, (int) $target->session_generation);
        self::assertSame(1, $other->session_generation);
    }

    public function test_merchant_cannot_call_super_admin_account_api(): void
    {
        $store = $this->store('merchant-no-admin');
        $otherStore = $this->store('merchant-no-admin-other');
        $merchant = User::factory()->merchant($store)->create();
        $otherMerchant = User::factory()->merchant($otherStore)->create();
        $this->merchantRequest($merchant)->getJson('/api/v1/admin/merchants')->assertForbidden();
        $this->merchantRequest($merchant)->patchJson("/api/v1/admin/merchants/{$merchant->id}/primary")->assertForbidden();
        $this->merchantRequest($merchant)->patchJson("/api/v1/admin/merchants/{$otherMerchant->id}", [
            'store_id' => $store->id,
        ])->assertForbidden();
    }

    public function test_merchant_self_update_cannot_change_role_tenant_primary_or_activation_state(): void
    {
        $store = $this->store('merchant-self-privilege');
        $otherStore = $this->store('merchant-self-other-store');
        $merchant = User::factory()->merchant($store)->create();
        $before = $merchant->fresh();

        $this->merchantRequest($merchant)->patchJson('/api/v1/merchant/account', [
            'name' => 'Attempted change',
            'role' => 'super_admin',
            'store_id' => $otherStore->id,
            'is_primary' => true,
            'activation_status' => 'pending_activation',
            'activated_at' => now()->toISOString(),
            'activation_expires_at' => now()->addYear()->toISOString(),
        ])->assertUnprocessable()->assertJsonValidationErrors([
            'role', 'store_id', 'is_primary', 'activation_status', 'activated_at', 'activation_expires_at',
        ]);

        $after = $merchant->fresh();
        self::assertSame($before->name, $after->name);
        self::assertSame('merchant', $after->role);
        self::assertSame($store->id, (int) $after->store_id);
        self::assertFalse($after->is_primary);
        self::assertSame('active', $after->activation_status);
        self::assertEquals($before->activated_at, $after->activated_at);
        self::assertEquals($before->activation_expires_at, $after->activation_expires_at);
    }

    public function test_super_admin_can_move_merchant_to_valid_store_but_cannot_change_its_role(): void
    {
        $sourceStore = $this->store('merchant-move-source');
        $destinationStore = $this->store('merchant-move-destination');
        $admin = User::factory()->superAdmin()->create();
        $merchant = User::factory()->merchant($sourceStore)->create();

        $this->adminRequest($admin)->patchJson("/api/v1/admin/merchants/{$merchant->id}", [
            'store_id' => $destinationStore->id,
            'role' => 'super_admin',
        ])->assertUnprocessable()->assertJsonValidationErrors('role');

        $this->adminRequest($admin)->patchJson("/api/v1/admin/merchants/{$merchant->id}", [
            'store_id' => $destinationStore->id,
        ])->assertOk()->assertJsonPath('data.store_id', $destinationStore->id);

        $this->assertDatabaseHas('users', [
            'id' => $merchant->id,
            'role' => 'merchant',
            'store_id' => $destinationStore->id,
        ]);

        $deletedStore = $this->store('merchant-move-deleted-destination');
        $deletedStore->delete();
        $this->adminRequest($admin)->patchJson("/api/v1/admin/merchants/{$merchant->id}", [
            'store_id' => $deletedStore->id,
        ])->assertUnprocessable()->assertJsonValidationErrors('store_id');

        $this->assertDatabaseHas('users', [
            'id' => $merchant->id,
            'role' => 'merchant',
            'store_id' => $destinationStore->id,
        ]);
    }

    public function test_primary_assignment_is_scoped_to_the_selected_merchants_store(): void
    {
        $storeA = $this->store('primary-scope-a');
        $storeB = $this->store('primary-scope-b');
        $admin = User::factory()->superAdmin()->create();
        $merchantA = User::factory()->merchant($storeA)->primary()->create();
        $merchantB = User::factory()->merchant($storeB)->primary(false)->create();

        $this->adminRequest($admin)->patchJson("/api/v1/admin/merchants/{$merchantB->id}/primary", ['store_id' => $storeA->id])
            ->assertOk()->assertJsonPath('data.store_id', $storeB->id)->assertJsonPath('data.is_primary', true);

        $this->assertDatabaseHas('users', ['id' => $merchantA->id, 'store_id' => $storeA->id, 'is_primary' => true]);
        $this->assertDatabaseHas('users', ['id' => $merchantB->id, 'store_id' => $storeB->id, 'is_primary' => true]);
    }

    public function test_store_list_reports_whether_a_primary_merchant_is_assigned(): void
    {
        $admin = User::factory()->superAdmin()->create();
        $withoutPrimary = $this->store('store-without-primary');
        $withPrimary = $this->store('store-with-primary');
        User::factory()->merchant($withPrimary)->primary()->create();

        $response = $this->adminRequest($admin)->getJson('/api/v1/admin/stores?per_page=100')->assertOk();
        $stores = collect($response->json('data'))->keyBy('id');

        self::assertFalse($stores[$withoutPrimary->id]['has_primary_merchant']);
        self::assertTrue($stores[$withPrimary->id]['has_primary_merchant']);
    }

    public function test_store_hard_delete_preserves_audit_and_is_rejected_when_store_has_dependents(): void
    {
        $admin = User::factory()->superAdmin()->create();
        $emptyStore = $this->store('safe-delete');
        $this->adminRequest($admin)->deleteJson("/api/v1/admin/stores/{$emptyStore->id}/force")->assertNoContent();
        $this->assertDatabaseMissing('stores', ['id' => $emptyStore->id]);
        $this->assertDatabaseHas('audit_logs', [
            'action' => 'store.force_deleted', 'entity_id' => $emptyStore->id, 'store_id' => null,
        ]);

        $usedStore = $this->store('blocked-delete');
        User::factory()->merchant($usedStore)->create();
        $this->adminRequest($admin)->deleteJson("/api/v1/admin/stores/{$usedStore->id}/force")
            ->assertUnprocessable()->assertJsonValidationErrors('store');
        $this->assertDatabaseHas('stores', ['id' => $usedStore->id]);
    }

    public function test_store_hard_delete_is_blocked_by_notification_history_without_partial_changes(): void
    {
        $admin = User::factory()->superAdmin()->create();
        $store = $this->store('notification-history');
        $recipientStore = $this->store('notification-recipient');
        $recipient = User::factory()->merchant($recipientStore)->create();
        $notification = MerchantNotification::query()->create([
            'store_id' => $store->id,
            'recipient_user_id' => $recipient->id,
            'sender_user_id' => $admin->id,
            'type' => 'store_expiry_warning',
            'title' => 'Expiry warning',
            'body' => 'Stored history',
            'dedupe_key' => hash('sha256', 'notification-history-test'),
            'sent_at' => now(),
        ]);

        $this->adminRequest($admin)->deleteJson("/api/v1/admin/stores/{$store->id}/force")
            ->assertUnprocessable()
            ->assertJsonValidationErrors('store')
            ->assertJsonPath('errors.store.0', 'Toko memiliki histori notifikasi; gunakan arsip/nonaktifkan untuk menjaga histori.');

        $this->assertDatabaseHas('stores', ['id' => $store->id]);
        $this->assertDatabaseHas('merchant_notifications', ['id' => $notification->id, 'store_id' => $store->id]);
        $this->assertDatabaseMissing('audit_logs', ['action' => 'store.force_deleted', 'entity_id' => $store->id]);
    }

    public function test_super_admin_can_change_store_slug_but_cannot_duplicate_one(): void
    {
        $admin = User::factory()->superAdmin()->create();
        $store = $this->store('slug-update');
        $otherStore = $this->store('slug-existing');

        $this->adminRequest($admin)->patchJson("/api/v1/admin/stores/{$store->id}", ['slug' => 'new-demo-slug'])
            ->assertOk()->assertJsonPath('data.slug', 'new-demo-slug');
        $this->assertDatabaseHas('stores', ['id' => $store->id, 'slug' => 'new-demo-slug']);

        $this->adminRequest($admin)->patchJson("/api/v1/admin/stores/{$store->id}", ['slug' => $otherStore->slug])
            ->assertUnprocessable()->assertJsonValidationErrors('slug');
    }

    private function store(string $suffix): Store
    {
        return Store::query()->create([
            'name' => 'Store '.$suffix,
            'slug' => 'store-'.$suffix,
            'is_active' => true,
            'expires_at' => now()->addYear(),
        ]);
    }

    private function adminRequest(User $admin): static
    {
        Auth::forgetGuards();
        app('session')->forgetDrivers();

        return $this->withSpaOrigin()->withSession(['auth_session_generation' => 1])->actingAs($admin, 'web');
    }

    private function merchantRequest(User $merchant): static
    {
        Auth::forgetGuards();
        app('session')->forgetDrivers();

        return $this->withSpaOrigin()->withSession(['auth_session_generation' => 1])->actingAs($merchant, 'web');
    }

    private function withSpaOrigin(): static
    {
        return $this->withHeaders(['Origin' => 'http://localhost:3000', 'Referer' => 'http://localhost:3000/']);
    }
}
