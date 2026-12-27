<?php

namespace App\Services\Merchant;

use App\Models\Order;
use App\Models\Queue;
use App\Models\QueueSession;
use App\Models\Store;
use App\Services\Subscription\SubscriptionService;
use Illuminate\Support\Facades\DB;

class MerchantDashboardService
{
    public function __construct(private readonly SubscriptionService $subscriptions) {}

    /** @return array<string, mixed> */
    public function summary(Store $store): array
    {
        $queueStatuses = ['waiting', 'called', 'in_service', 'skipped', 'completed', 'cancelled'];
        $orderStatuses = ['pending', 'confirmed', 'preparing', 'ready', 'completed', 'cancelled'];
        $session = QueueSession::query()
            ->where('store_id', $store->id)
            ->where('status', 'active')
            ->latest('id')
            ->first();

        $queueCounts = array_fill_keys($queueStatuses, 0);
        if ($session !== null) {
            $rows = Queue::query()
                ->where('store_id', $store->id)
                ->where('queue_session_id', $session->id)
                ->select('status', DB::raw('COUNT(*) as aggregate'))
                ->groupBy('status')
                ->pluck('aggregate', 'status');
            foreach ($rows as $status => $count) {
                $queueCounts[$status] = (int) $count;
            }
        }

        $orderCounts = array_fill_keys($orderStatuses, 0);
        $rows = Order::query()
            ->where('store_id', $store->id)
            ->select('status', DB::raw('COUNT(*) as aggregate'))
            ->groupBy('status')
            ->pluck('aggregate', 'status');
        foreach ($rows as $status => $count) {
            $orderCounts[$status] = (int) $count;
        }

        $subscription = $this->subscriptions->currentSubscription($store);

        return [
            'store' => $store,
            'subscription' => $subscription === null ? null : [
                'id' => $subscription->id,
                'status' => $subscription->status,
                'plan' => $subscription->plan?->only(['id', 'code', 'name']),
                'current_period_start' => $subscription->current_period_start?->toIso8601String(),
                'current_period_end' => $subscription->current_period_end?->toIso8601String(),
                'trial_ends_at' => $subscription->trial_ends_at?->toIso8601String(),
            ],
            'can_operate' => $this->subscriptions->canOperate($store),
            'queue_session' => $session === null ? null : [
                'session_code' => $session->session_code,
                'session_date' => $session->session_date?->toDateString(),
                'status' => $session->status,
                'last_queue_number' => $session->last_queue_number,
                'opened_at' => $session->opened_at?->toIso8601String(),
            ],
            'queue_counts' => $queueCounts,
            'order_counts' => $orderCounts,
        ];
    }
}
