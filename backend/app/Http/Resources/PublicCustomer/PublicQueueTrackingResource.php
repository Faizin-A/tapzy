<?php

namespace App\Http\Resources\PublicCustomer;

use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Queue;
use App\Models\QueueSession;
use App\Models\Store;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Formats a customer queue-tracking snapshot. Only fields that are safe for
 * the holder of the access token are exposed; internal IDs, token hashes, and
 * customer PII are never included.
 *
 * @property array{
 *   queue: Queue,
 *   session: QueueSession,
 *   store: Store,
 *   waiting_ahead: int,
 *   estimated_wait_minutes: int,
 *   is_session_active: bool,
 * } $resource
 */
class PublicQueueTrackingResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        /** @var Queue $queue */
        $queue = $this->resource['queue'];

        /** @var QueueSession $session */
        $session = $this->resource['session'];

        /** @var Store $store */
        $store = $this->resource['store'];

        $queueList = $this->resource['queue_list'];
        /** @var Order|null $order */
        $order = $this->resource['order'] ?? null;

        $serving = $queueList->first(fn ($q) => in_array($q->status, ['in_service', 'called'], true));

        return [
            'queue_number' => (int) $queue->queue_number,
            'formatted_number' => (string) $queue->formatted_number,
            'status' => (string) $queue->status,
            'order' => $order === null ? null : [
                'order_code' => (string) $order->order_code,
                'status' => (string) $order->status,
                'payment_status' => (string) $order->payment_status,
                'paid_at' => $order->paid_at?->toIso8601String(),
                'total_items' => (int) $order->total_items,
                'total_price' => (string) $order->total_price,
                'notes' => $order->notes,
                'items' => $order->items->map(fn (OrderItem $item): array => [
                    'product_name' => (string) $item->product_name_snapshot,
                    'unit_price' => (string) $item->unit_price_snapshot,
                    'quantity' => (int) $item->quantity,
                    'subtotal' => (string) $item->subtotal,
                    'notes' => $item->notes,
                ])->values()->all(),
            ],
            'waiting_ahead' => (int) $this->resource['waiting_ahead'],
            'estimated_wait_minutes' => (int) $this->resource['estimated_wait_minutes'],
            'created_at' => $queue->created_at?->toIso8601String(),
            'called_at' => $queue->called_at?->toIso8601String(),
            'served_at' => $queue->served_at?->toIso8601String(),
            'completed_at' => $queue->completed_at?->toIso8601String(),
            'cancelled_at' => $queue->cancelled_at?->toIso8601String(),
            'session' => [
                'session_code' => (string) $session->session_code,
                'session_date' => $session->session_date?->toDateString(),
                'is_active' => (bool) $this->resource['is_session_active'],
                'currently_serving' => $serving?->formatted_number,
            ],
            'store' => [
                'name' => (string) $store->name,
                'queue_prefix' => (string) $store->queue_prefix,
            ],
            'queue_list' => $this->resource['queue_list']->map(fn ($q) => [
                'formatted_number' => (string) $q->formatted_number,
                'customer_name' => (int) $q->id === (int) $queue->id ? $queue->customer_name : null,
                'status' => (string) $q->status,
            ])->values(),
        ];
    }
}
