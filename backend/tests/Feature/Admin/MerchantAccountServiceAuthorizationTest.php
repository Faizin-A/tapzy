<?php

namespace Tests\Feature\Admin;

use App\Models\Store;
use App\Models\User;
use App\Services\Admin\MerchantAccountService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\TestCase;

class MerchantAccountServiceAuthorizationTest extends TestCase
{
    use RefreshDatabase;

    public function test_merchant_actor_is_rejected_by_every_administrative_merchant_service_operation(): void
    {
        $store = $this->store('phase3-unauthorized-a');
        $targetStore = $this->store('phase3-unauthorized-b');
        $actor = User::factory()->merchant($store)->create();
        $target = User::factory()->merchant($store)->create();
        $service = app(MerchantAccountService::class);

        $operations = [
            'create' => fn () => $service->create([
                'name' => 'Must not be created',
                'username' => 'must-not-exist',
                'email' => 'must-not-exist@example.test',
                'password' => 'Safe-Password-123',
                'store_id' => $store->id,
            ], $actor),
            'update' => fn () => $service->update($target, ['store_id' => $targetStore->id], $actor),
            'setActive' => fn () => $service->setActive($target, false, $actor),
            'resetPassword' => fn () => $service->resetPassword($target, 'Changed-Password-123', $actor),
            'delete' => fn () => $service->permanentlyDeleteIfUnreferenced($target, $actor),
            'promotePrimary' => fn () => $service->promotePrimary($target, $actor),
        ];

        foreach ($operations as $name => $operation) {
            try {
                $operation();
                $this->fail("Merchant actor must not invoke {$name}.");
            } catch (HttpException $exception) {
                $this->assertSame(403, $exception->getStatusCode(), "Unexpected status for {$name}.");
            }
        }

        $this->assertDatabaseCount('users', 2);
        $this->assertDatabaseHas('users', [
            'id' => $target->id,
            'role' => 'merchant',
            'store_id' => $store->id,
            'deleted_at' => null,
        ]);
        $this->assertDatabaseMissing('users', ['email' => 'must-not-exist@example.test']);
    }

    public function test_super_admin_can_move_merchant_to_a_valid_store_without_changing_role(): void
    {
        $sourceStore = $this->store('phase3-move-source');
        $destinationStore = $this->store('phase3-move-destination');
        $admin = User::factory()->superAdmin()->create();
        $merchant = User::factory()->merchant($sourceStore)->create();

        $updated = app(MerchantAccountService::class)->update(
            $merchant,
            ['store_id' => $destinationStore->id],
            $admin,
        );

        $this->assertSame('merchant', $updated->role);
        $this->assertSame($destinationStore->id, (int) $updated->store_id);
        $this->assertDatabaseHas('users', [
            'id' => $merchant->id,
            'role' => 'merchant',
            'store_id' => $destinationStore->id,
        ]);
    }

    private function store(string $slug): Store
    {
        return Store::query()->create([
            'store_code' => 'TAPZY-'.strtoupper(bin2hex(random_bytes(4))),
            'name' => $slug,
            'slug' => $slug,
            'is_active' => true,
            'expires_at' => now()->addYear(),
        ]);
    }
}
