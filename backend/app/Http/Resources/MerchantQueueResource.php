<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class MerchantQueueResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $order = $this->resource->relationLoaded('order')
            ? $this->resource->getRelation('order')
            : null;

        $items = $order !== null && $order->relationLoaded('items')
            ? $order->getRelation('items')->map(fn ($item): array => [
                'id' => (int) $item->id,
                'product_id' => $item->product_id === null ? null : (int) $item->product_id,
                'product_name' => (string) $item->product_name_snapshot,
                'unit_price' => (string) $item->unit_price_snapshot,
                'quantity' => (int) $item->quantity,
                'subtotal' => (string) $item->subtotal,
                'notes' => $item->notes,
            ])->values()->all()
            : [];

        return [
            'id' => (int) $this->id,
            'queue_number' => (int) $this->queue_number,
            'formatted_number' => (string) $this->formatted_number,
            'customer_name' => $this->customer_name,
            'customer_phone' => $this->customer_phone,
            'queue_notes' => $this->notes,
            'source' => (string) $this->source,
            'status' => (string) $this->status,
            'created_at' => $this->created_at?->toIso8601String(),
            'called_at' => $this->called_at?->toIso8601String(),
            'served_at' => $this->served_at?->toIso8601String(),
            'completed_at' => $this->completed_at?->toIso8601String(),
            'cancelled_at' => $this->cancelled_at?->toIso8601String(),
            'has_order' => $this->relationLoaded('order') && $order !== null,
            'order' => $this->relationLoaded('order') && $order !== null ? [
                'id' => (int) $order->id,
                'order_code' => (string) $order->order_code,
                'status' => (string) $order->status,
                'payment_status' => (string) $order->payment_status,
                'paid_at' => $order->paid_at?->toIso8601String(),
                'total_items' => (int) $order->total_items,
                'total_price' => (string) $order->total_price,
                'notes' => $order->notes,
                'completed_at' => $order->completed_at?->toIso8601String(),
                'items' => $items,
            ] : null,
        ];
    }
}
