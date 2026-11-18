<?php

namespace App\Services\Merchant;

use App\Models\Order;
use App\Models\Queue;
use App\Models\QueueSession;
use App\Models\Store;

class DailyReportService
{
    /** @return array<string, mixed> */
    public function summary(Store $store, string $startDate, string $endDate): array
    {
        $sessions = QueueSession::query()
            ->where('store_id', $store->id)
            ->whereDate('session_date', '>=', $startDate)
            ->whereDate('session_date', '<=', $endDate)
            ->orderBy('opened_at')
            ->get(['id', 'session_code', 'session_date', 'status', 'opened_at', 'closed_at']);

        $queues = $sessions->isEmpty()
            ? collect()
            : Queue::query()
                ->with(['order.items', 'queueSession'])
                ->where('store_id', $store->id)
                ->whereIn('queue_session_id', $sessions->pluck('id'))
                ->orderBy('queue_number')
                ->get();

        $completedOrders = Order::query()
            ->where('store_id', $store->id)
            ->where('status', 'completed')
            ->whereDate('completed_at', '>=', $startDate)
            ->whereDate('completed_at', '<=', $endDate);

        $activeStatuses = ['waiting', 'called', 'in_service', 'skipped'];

        $details = $queues->map(function (Queue $queue): array {
            $items = $queue->order?->items?->map(fn ($item): array => [
                'product_name' => (string) $item->product_name_snapshot,
                'quantity' => (int) $item->quantity,
                'unit_price' => (string) $item->unit_price_snapshot,
                'subtotal' => (string) $item->subtotal,
                'notes' => $item->notes,
            ])->values()->all() ?? [];

            return [
                'id' => (int) $queue->id,
                'session_date' => $queue->queueSession?->session_date?->toDateString() ?? $startDate,
                'session_code' => $queue->queueSession?->session_code,
                'formatted_number' => (string) $queue->formatted_number,
                'customer_name' => $queue->customer_name,
                'customer_phone' => $queue->customer_phone,
                'status' => (string) $queue->status,
                'has_order' => $queue->order !== null,
                'order_code' => $queue->order?->order_code,
                'order_status' => $queue->order?->status,
                'order_total' => $queue->order === null ? null : (string) $queue->order->total_price,
                'item_count' => array_sum(array_column($items, 'quantity')),
                'items' => $items,
                'created_at' => $queue->created_at?->toIso8601String(),
                'created_time' => $queue->created_at?->format('H:i:s'),
                'completed_at' => $queue->completed_at?->toIso8601String(),
                'cancelled_at' => $queue->cancelled_at?->toIso8601String(),
            ];
        })->values()->all();

        return [
            'date' => $startDate,
            'session_count' => $sessions->count(),
            'sessions' => $sessions->map(fn (QueueSession $session): array => [
                'session_code' => (string) $session->session_code,
                'status' => (string) $session->status,
                'opened_at' => $session->opened_at?->toIso8601String(),
                'closed_at' => $session->closed_at?->toIso8601String(),
            ])->values()->all(),
            'period_start' => $startDate,
            'period_end' => $endDate,
            'total_queues' => $queues->count(),
            'completed_queues' => $queues->where('status', 'completed')->count(),
            'cancelled_queues' => $queues->where('status', 'cancelled')->count(),
            'skipped_queues' => $queues->where('status', 'skipped')->count(),
            'active_queues' => $queues->whereIn('status', $activeStatuses)->count(),
            'completed_orders' => (clone $completedOrders)->count(),
            'revenue' => (string) (clone $completedOrders)->sum('total_price'),
            'details' => $details,
        ];
    }

    /** @return array<int, array<int, string|int|float|null>> */
    public function csvRows(array $report): array
    {
        $rows = [[
            'No',
            'Tanggal',
            'Waktu',
            'Nomor Antrean',
            'Nama Pelanggan',
            'Nomor WhatsApp',
            'Item Pesanan',
            'Jumlah Item',
            'Total Transaksi',
            'Status Antrean',
        ]];

        $number = 1;
        foreach ($report['details'] as $detail) {
            $itemSummary = implode('; ', array_map(
                static fn (array $item): string => $item['product_name'].' x'.$item['quantity'],
                $detail['items'] ?? []
            ));

            $rows[] = [
                $number++,
                $detail['session_date'] ?? $report['period_start'],
                $detail['created_time'] ?? '',
                $this->safeCsvValue($detail['formatted_number']),
                $this->safeCsvValue($detail['customer_name'] ?? ''),
                $this->safeCsvValue($detail['customer_phone'] ?? ''),
                $this->safeCsvValue($itemSummary),
                $detail['item_count'] ?? 0,
                $detail['order_total'] ?? '',
                $detail['status'],
            ];
        }

        return $rows;
    }

    private function safeCsvValue(?string $value): string
    {
        $value = (string) ($value ?? '');

        return preg_match('/^[=+\-@\t\r]/', $value) === 1 ? "'".$value : $value;
    }
}
