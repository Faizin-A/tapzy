<?php

namespace Tests\Feature\Admin;

use App\Models\PlatformOrder;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class PlatformOperationsTest extends TestCase
{
    use RefreshDatabase;

    public function test_legacy_platform_order_tables_are_retained_but_operational_routes_are_removed(): void
    {
        $admin = User::factory()->superAdmin()->create();

        $this->assertTrue(Schema::hasTable('platform_orders'));
        $this->assertTrue(Schema::hasTable('platform_order_items'));
        $this->assertTrue(Schema::hasTable('fulfillment_artifacts'));
        $this->assertTrue(Schema::hasTable('shipments'));

        PlatformOrder::query()->create([
            'order_number' => 'PO-LEGACY-001',
            'status' => 'payment_pending',
            'created_by_user_id' => $admin->id,
        ]);

        $this->getJson('/api/v1/admin/platform-orders')->assertNotFound();
        $this->getJson('/api/v1/admin/fulfillment-artifacts')->assertNotFound();
        $this->getJson('/api/v1/admin/shipments')->assertNotFound();

        $this->assertDatabaseHas('platform_orders', ['order_number' => 'PO-LEGACY-001']);
    }
}
