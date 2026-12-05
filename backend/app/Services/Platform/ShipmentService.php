<?php

namespace App\Services\Platform;

use App\Models\PlatformOrder;
use App\Models\Shipment;
use App\Models\User;
use App\Services\Audit\AuditLogService;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class ShipmentService
{
    public function __construct(private readonly AuditLogService $audit) {}

    public function start(PlatformOrder $order, User $actor, array $data = []): Shipment
    {
        return DB::transaction(function () use ($order, $actor, $data): Shipment {
            $locked = PlatformOrder::query()->whereKey($order->id)->lockForUpdate()->firstOrFail();
            if ($locked->shipment()->exists()) {
                return $locked->shipment()->with('items')->firstOrFail();
            }
            $items = $locked->items()->where('status', '!=', 'cancelled')->with('artifacts')->get();
            if ($items->isEmpty() || $items->contains(fn ($item) => $item->status !== 'provisioned' || ! $item->artifacts->contains(fn ($artifact) => $artifact->status === 'ready' && $artifact->expires_at?->isFuture()))) {
                throw ValidationException::withMessages(['order' => 'Order belum siap dikirim.']);
            }
            $shipment = Shipment::create(['platform_order_id' => $locked->id, 'status' => 'processing', 'carrier' => $data['carrier'] ?? null, 'tracking_number' => $data['tracking_number'] ?? null, 'created_by_user_id' => $actor->id]);
            foreach ($items as $item) {
                $shipment->items()->create(['platform_order_item_id' => $item->id]);
            }
            $locked->update(['status' => 'fulfillment_started']);
            $this->audit->recordPlatform('shipment.created', Shipment::class, $shipment->id, $actor, [], ['platform_order_id' => $locked->id, 'item_count' => $items->count()]);

            return $shipment->load('items');
        });
    }
}
