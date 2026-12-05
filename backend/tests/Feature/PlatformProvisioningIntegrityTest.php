<?php

namespace Tests\Feature;

use App\Models\ActivationCode;
use App\Models\NfcCard;
use App\Models\NfcCardInventory;
use App\Models\PlatformOrder;
use App\Models\PlatformOrderItem;
use App\Models\Store;
use App\Models\User;
use App\Services\Platform\ProvisioningService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class PlatformProvisioningIntegrityTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config([
            'services.tapzy.activation_pepper' => 'phase-regression-test-activation-pepper',
            'services.tapzy.artifact_key' => 'phase-regression-test-artifact-key',
            'services.tapzy.artifact_key_id' => 'phase-regression-test-key-id',
        ]);
        Storage::fake('local');
    }

    public function test_provisioning_binds_card_and_pending_merchant_to_the_resolved_store(): void
    {
        $admin = User::factory()->superAdmin()->create();
        $store = Store::query()->create([
            'store_code' => 'TAPZY-REGRESSION',
            'name' => 'Provisioning target',
            'slug' => 'provisioning-target',
            'is_active' => true,
            'expires_at' => now()->addYear(),
        ]);
        $order = PlatformOrder::query()->create([
            'order_number' => 'PO-REG-'.strtoupper(bin2hex(random_bytes(4))),
            'status' => 'provisioning',
            'payment_status' => 'paid',
            'provisioning_status' => 'in_progress',
            'created_by_user_id' => $admin->id,
        ]);
        $item = PlatformOrderItem::query()->create([
            'platform_order_id' => $order->id,
            'quantity' => 1,
            'idempotency_key' => 'provisioning-'.bin2hex(random_bytes(8)),
            'store_id' => $store->id,
        ]);
        $inventory = NfcCardInventory::query()->create([
            'uid' => 'REG-'.strtoupper(bin2hex(random_bytes(6))),
            'raw_uid' => 'regression-card',
            'technology' => 'test',
            'card_type' => 'test',
            'status' => 'available',
        ]);

        $result = app(ProvisioningService::class)->provision($item);
        $provisioned = $result['item']->fresh(['store', 'merchant']);
        $card = NfcCard::withoutGlobalScopes()->findOrFail($provisioned->nfc_card_id);

        $this->assertSame($store->id, $provisioned->store_id);
        $this->assertSame($store->id, $card->store_id);
        $this->assertSame($inventory->id, $card->inventory_id);
        $this->assertSame('merchant', $provisioned->merchant->role);
        $this->assertSame($store->id, $provisioned->merchant->store_id);
        $this->assertSame('pending_activation', $provisioned->merchant->activation_status);
        $this->assertTrue($provisioned->merchant->is_primary);
        $this->assertSame('allocated', $inventory->fresh()->status);
        $this->assertNotNull($result['activation_code']);
        $activationCode = ActivationCode::query()->where('platform_order_item_id', $item->id)->sole();
        $this->assertSame('active', $activationCode->status);
        $this->assertDatabaseHas('audit_logs', [
            'action' => 'platform_order.provisioning_succeeded',
            'entity_id' => $result['item']->id,
        ]);

        $retry = app(ProvisioningService::class)->provision($result['item']);
        $this->assertNull($retry['activation_code']);
        $this->assertSame(1, NfcCard::withoutGlobalScopes()->where('store_id', $store->id)->count());
        $this->assertSame(1, User::query()->where('store_id', $store->id)->where('role', 'merchant')->count());
        $this->assertSame(1, ActivationCode::query()->where('platform_order_item_id', $item->id)->count());
        $this->assertSame(1, $result['item']->attempts()->count());
    }
}
