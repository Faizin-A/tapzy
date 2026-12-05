<?php

namespace Tests\Feature;

use App\Models\Store;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use LogicException;
use Tests\TestCase;

class UserStoreModelTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        self::assertSame('sqlite', DB::connection()->getDriverName());
        self::assertSame(':memory:', DB::connection()->getDatabaseName());

        Schema::dropIfExists('users');
        Schema::dropIfExists('stores');

        Schema::create('stores', function (Blueprint $table) {
            $table->id();
            $table->string('name', 150);
            $table->string('slug', 150)->unique();
            $table->dateTime('expires_at');
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::create('users', function (Blueprint $table) {
            $table->id();
            $table->string('name', 150);
            $table->string('username', 50)->nullable();
            $table->string('email')->unique();
            $table->timestamp('email_verified_at')->nullable();
            $table->string('password');
            $table->rememberToken();
            $table->string('role');
            $table->foreignId('store_id')->nullable()->constrained()->restrictOnDelete();
            $table->boolean('is_primary')->default(false);
            $table->string('activation_status', 32)->default('active');
            $table->timestamp('activated_at')->nullable();
            $table->timestamp('activation_expires_at')->nullable();
            $table->timestamps();
            $table->softDeletes();
            $table->unsignedBigInteger('session_generation')->default(1);
        });
    }

    public function test_valid_role_and_store_combinations_can_be_created(): void
    {
        $store = $this->createStore();

        $merchant = $this->createUser('merchant', $store->id);
        $superAdmin = $this->createUser('super_admin', null);

        $this->assertDatabaseHas('users', [
            'id' => $merchant->id,
            'role' => 'merchant',
            'store_id' => $store->id,
        ]);
        $this->assertDatabaseHas('users', [
            'id' => $superAdmin->id,
            'role' => 'super_admin',
            'store_id' => null,
        ]);
    }

    public function test_invalid_role_and_store_combinations_are_rejected_on_create(): void
    {
        $store = $this->createStore();
        $user = new User(['name' => 'Invalid merchant', 'email' => 'invalid@example.test']);
        $user->role = 'merchant';
        $user->store_id = null;

        try {
            $user->save();
            $this->fail('A merchant without a store must be rejected.');
        } catch (ValidationException) {
            $this->assertDatabaseMissing('users', ['email' => 'invalid@example.test']);
        }

        $invalidAdmin = new User(['name' => 'Invalid admin', 'email' => 'admin@example.test']);
        $invalidAdmin->role = 'super_admin';
        $invalidAdmin->store_id = $store->id;

        try {
            $invalidAdmin->save();
            $this->fail('A super admin assigned to a store must be rejected.');
        } catch (ValidationException) {
            $this->assertDatabaseMissing('users', ['email' => 'admin@example.test']);
        }
    }

    public function test_invalid_role_and_store_combinations_are_rejected_on_update(): void
    {
        $store = $this->createStore();
        $merchant = $this->createUser('merchant', $store->id);

        $merchant->store_id = null;

        try {
            $merchant->save();
            $this->fail('Removing a merchant store must be rejected.');
        } catch (ValidationException) {
            $this->assertSame($store->id, $merchant->fresh()->store_id);
        }

        $merchant->store_id = $store->id;
        $merchant->role = 'super_admin';

        try {
            $merchant->save();
            $this->fail('Changing a merchant to super admin while retaining a store must be rejected.');
        } catch (ValidationException) {
            $this->assertSame('merchant', $merchant->fresh()->role);
        }
    }

    public function test_user_and_store_relationships_are_configured(): void
    {
        $store = $this->createStore();
        $merchant = $this->createUser('merchant', $store->id);

        $this->assertInstanceOf(Store::class, $merchant->store);
        $this->assertSame($store->id, $merchant->store->id);
        $this->assertTrue($store->users->contains('id', $merchant->id));
    }

    public function test_user_and_store_use_soft_deletes(): void
    {
        $store = $this->createStore();
        $merchant = $this->createUser('merchant', $store->id);

        $merchant->delete();
        $store->delete();

        $this->assertNull(User::find($merchant->id));
        $this->assertNotNull(User::withTrashed()->find($merchant->id)?->deleted_at);
        $this->assertNull(Store::find($store->id));
        $this->assertNotNull(Store::withTrashed()->find($store->id)?->deleted_at);
    }

    public function test_normal_mass_assignment_cannot_set_role_or_store_id(): void
    {
        $store = $this->createStore();

        $user = new User([
            'name' => 'Request user',
            'email' => 'request@example.test',
            'role' => 'merchant',
            'store_id' => $store->id,
            'is_primary' => true,
            'activation_status' => 'pending_activation',
            'activated_at' => now(),
            'activation_expires_at' => now()->addDay(),
        ]);

        $this->assertNull($user->role);
        $this->assertNull($user->store_id);
        $this->assertNull($user->is_primary);
        $this->assertNull($user->activation_status);
        $this->assertNull($user->activated_at);
        $this->assertNull($user->activation_expires_at);

        $merchant = $this->createUser('merchant', $store->id)->fresh();
        $sensitive = [
            'role' => 'super_admin',
            'store_id' => null,
            'is_primary' => true,
            'activation_status' => 'pending_activation',
            'activated_at' => now(),
            'activation_expires_at' => now()->addDay(),
        ];
        $merchant->fill($sensitive);

        $this->assertSame('merchant', $merchant->role);
        $this->assertSame($store->id, $merchant->store_id);
        $this->assertFalse($merchant->is_primary);
        $this->assertSame('active', $merchant->activation_status);
        $this->assertNull($merchant->activated_at);
        $this->assertNull($merchant->activation_expires_at);

        $merchant->update($sensitive);
        $this->assertSame('merchant', $merchant->fresh()->role);
        $this->assertSame($store->id, $merchant->fresh()->store_id);
        $this->assertFalse($merchant->fresh()->is_primary);
        $this->assertSame('active', $merchant->fresh()->activation_status);
    }

    public function test_safe_profile_attributes_remain_mass_assignable_and_password_is_hashed(): void
    {
        $user = new User([
            'name' => 'Safe profile',
            'email' => 'safe-profile@example.test',
            'password' => 'plaintext-password',
        ]);
        $user->role = 'super_admin';
        $user->store_id = null;
        $user->save();

        $this->assertSame('Safe profile', $user->name);
        $this->assertSame('safe-profile@example.test', $user->email);
        $this->assertTrue(Hash::check('plaintext-password', $user->fresh()->password));
    }

    public function test_user_builder_rejects_bulk_updates_to_privileged_and_activation_fields(): void
    {
        $store = $this->createStore();
        $otherStore = Store::create([
            'name' => 'Other store',
            'slug' => 'other-store',
            'expires_at' => now()->addYear(),
        ]);
        $merchant = $this->createUser('merchant', $store->id);
        $original = $merchant->fresh();
        $sensitiveUpdates = [
            'role' => 'super_admin',
            'store_id' => $otherStore->id,
            'is_primary' => true,
            'activation_status' => 'pending_activation',
            'activated_at' => now(),
            'activation_expires_at' => now()->addDay(),
        ];

        foreach ($sensitiveUpdates as $field => $value) {
            try {
                User::query()->whereKey($merchant->id)->update([$field => $value]);
                $this->fail("Bulk update of {$field} must be rejected.");
            } catch (LogicException $exception) {
                $this->assertStringContainsString('privilege and tenant', $exception->getMessage());
            }

            $this->assertDatabaseHas('users', [
                'id' => $merchant->id,
                'role' => 'merchant',
                'store_id' => $store->id,
                'is_primary' => $original->is_primary,
                'activation_status' => $original->activation_status,
            ]);
        }

        try {
            User::query()->whereKey($merchant->id)->update(['users.store_id' => $otherStore->id]);
            $this->fail('Qualified tenant columns must also be rejected.');
        } catch (LogicException $exception) {
            $this->assertStringContainsString('privilege and tenant', $exception->getMessage());
        }
    }

    public function test_user_builder_still_allows_bulk_updates_to_safe_profile_fields(): void
    {
        $merchant = $this->createUser('merchant', $this->createStore()->id);

        $updated = User::query()->whereKey($merchant->id)->update(['name' => 'Updated safely']);

        $this->assertSame(1, $updated);
        $this->assertSame('Updated safely', $merchant->fresh()->name);
    }

    public function test_user_builder_rejects_upsert_that_would_change_sensitive_fields(): void
    {
        $store = $this->createStore();
        $otherStore = Store::create([
            'name' => 'Upsert other store',
            'slug' => 'upsert-other-store',
            'expires_at' => now()->addYear(),
        ]);
        $merchant = $this->createUser('merchant', $store->id);

        try {
            User::query()->upsert([
                [
                    'id' => $merchant->id,
                    'name' => 'Attempted upsert',
                    'role' => 'super_admin',
                    'store_id' => $otherStore->id,
                ],
            ], ['id'], ['name', 'role', 'store_id']);
            $this->fail('Upsert must reject sensitive user attributes.');
        } catch (LogicException $exception) {
            $this->assertStringContainsString('privilege and tenant', $exception->getMessage());
        }

        $this->assertDatabaseHas('users', [
            'id' => $merchant->id,
            'name' => $merchant->name,
            'role' => 'merchant',
            'store_id' => $store->id,
        ]);
    }

    public function test_session_generation_is_not_mass_assignable(): void
    {
        $user = new User([
            'name' => 'Generation test',
            'email' => 'generation@example.test',
            'session_generation' => 999,
        ]);

        $this->assertNull($user->session_generation);
    }

    public function test_bulk_user_delete_and_restore_are_rejected(): void
    {
        $store = $this->createStore();
        $merchant = $this->createUser('merchant', $store->id);

        try {
            User::query()->whereKey($merchant->id)->update(['deleted_at' => now()]);
            $this->fail('Bulk soft-delete updates must use UserSessionRevocationService.');
        } catch (LogicException) {
            $this->assertNull($merchant->fresh()->deleted_at);
        }

        try {
            User::query()->whereKey($merchant->id)->update(['session_generation' => 999]);
            $this->fail('Session generation updates must use UserSessionRevocationService.');
        } catch (LogicException) {
            $this->assertSame(1, $merchant->fresh()->session_generation);
        }

        try {
            User::query()->whereKey($merchant->id)->delete();
            $this->fail('Bulk user deletion must use UserSessionRevocationService.');
        } catch (LogicException) {
            $this->assertNull($merchant->fresh()->deleted_at);
        }

        $merchant->delete();
        $generationAfterDelete = $merchant->session_generation;

        try {
            User::withTrashed()->whereKey($merchant->id)->restore();
            $this->fail('Bulk user restoration must use UserSessionRevocationService.');
        } catch (LogicException) {
            $trashedMerchant = User::withTrashed()->findOrFail($merchant->id);
            $this->assertNotNull($trashedMerchant->deleted_at);
            $this->assertSame($generationAfterDelete, $trashedMerchant->session_generation);
        }
    }

    public function test_factory_requires_an_explicit_valid_role_state(): void
    {
        try {
            User::factory()->create();
            $this->fail('A factory without a role/store state must not create an invalid user.');
        } catch (LogicException) {
            $this->assertDatabaseCount('users', 0);
        }

        $superAdmin = User::factory()->superAdmin()->create();
        $store = $this->createStore();
        $merchant = User::factory()->merchant($store)->create();
        $protectedFactoryUser = User::factory()->superAdmin()->create([
            'role' => 'merchant',
            'store_id' => $store->id,
            'is_primary' => true,
            'activation_status' => 'pending_activation',
        ]);

        $this->assertSame('super_admin', $superAdmin->role);
        $this->assertNull($superAdmin->store_id);
        $this->assertSame('merchant', $merchant->role);
        $this->assertSame($store->id, $merchant->store_id);
        $this->assertSame('super_admin', $protectedFactoryUser->role);
        $this->assertNull($protectedFactoryUser->store_id);
        $this->assertFalse($protectedFactoryUser->is_primary);
        $this->assertSame('active', $protectedFactoryUser->activation_status);
    }

    public function test_database_seeder_creates_one_super_admin_with_model_events_enabled(): void
    {
        $previousPassword = getenv('TAPZY_SUPER_ADMIN_PASSWORD');
        $seedPassword = Str::random(64);
        $savingEvents = 0;

        putenv('TAPZY_SUPER_ADMIN_PASSWORD='.$seedPassword);
        User::saving(function () use (&$savingEvents): void {
            $savingEvents++;
        });

        try {
            $this->seed(DatabaseSeeder::class);

            $this->assertSame(1, $savingEvents);
            $this->assertDatabaseCount('users', 1);
            $this->assertDatabaseCount('stores', 0);

            $superAdmin = User::query()->sole();
            $this->assertSame('super_admin', $superAdmin->role);
            $this->assertNull($superAdmin->store_id);
            $this->assertTrue(Hash::check($seedPassword, $superAdmin->password));
        } finally {
            if ($previousPassword === false) {
                putenv('TAPZY_SUPER_ADMIN_PASSWORD');
            } else {
                putenv('TAPZY_SUPER_ADMIN_PASSWORD='.$previousPassword);
            }
        }
    }

    public function test_merchant_factory_rejects_unsaved_or_soft_deleted_store(): void
    {
        $unsavedStore = new Store(['name' => 'Unsaved', 'slug' => 'unsaved']);

        try {
            User::factory()->merchant($unsavedStore);
            $this->fail('A merchant factory state must require a persisted store.');
        } catch (LogicException) {
            $this->assertDatabaseCount('users', 0);
        }

        $deletedStore = $this->createStore();
        $deletedStore->delete();

        try {
            User::factory()->merchant($deletedStore);
            $this->fail('A merchant factory state must reject a soft-deleted store.');
        } catch (LogicException) {
            $this->assertDatabaseCount('users', 0);
        }
    }

    private function createStore(): Store
    {
        return Store::create([
            'name' => 'Test Store',
            'slug' => 'test-store',
            'expires_at' => now()->addYear(),
        ]);
    }

    private function createUser(string $role, ?int $storeId): User
    {
        $user = new User([
            'name' => ucfirst($role),
            'email' => $role.'-'.uniqid().'@example.test',
            'password' => 'secret',
        ]);
        $user->role = $role;
        $user->store_id = $storeId;
        $user->save();

        return $user;
    }
}
