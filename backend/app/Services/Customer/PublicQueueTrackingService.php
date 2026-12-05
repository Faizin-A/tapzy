<?php

namespace App\Services\Customer;

use App\Events\QueueChanged;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Queue;
use App\Models\QueueSession;
use App\Models\Scopes\TenantScope;
use App\Models\Store;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;

/**
 * Resolves a customer queue access token into a safe, read-only tracking
 * snapshot. The access token is a bearer capability: the plaintext value is
 * hashed with SHA-256 before lookup and is never persisted or logged here.
 * Other customers' names are excluded from the queue list; only the ticket
 * owned by the access token may include its customer name.
 */
class PublicQueueTrackingService
{
    /**
     * Resolve the queue for the given plaintext access token and compute the
     * customer-facing tracking snapshot. Returns null when the token is
     * malformed, unknown, or the owning store has been soft-deleted.
     *
     * @return array{
     *   queue: Queue,
     *   session: QueueSession,
     *   store: Store,
     *   order: Order|null,
     *   waiting_ahead: int,
     *   estimated_wait_minutes: int,
     *   is_session_active: bool,
     *   queue_list: Collection,
     * }|null
     */
    public function track(string $accessToken): ?array
    {
        if (! preg_match('/^[A-Za-z0-9]{40}$/', $accessToken)) {
            return null;
        }

        $queue = Queue::withoutGlobalScope(TenantScope::class)
            ->where('access_token_hash', hash('sha256', $accessToken))
            ->first();

        if ($queue === null) {
            return null;
        }

        // Store uses SoftDeletes, so a soft-deleted store resolves to null and
        // the ticket becomes untrackable. Inactive/expired stores remain
        // trackable as long as the store row still exists.
        $store = Store::query()->whereKey($queue->store_id)->first();

        if ($store === null) {
            return null;
        }

        // QueueSession is tenant-scoped, so load it explicitly with the store
        // filter taken from the resolved queue instead of the request.
        $session = QueueSession::withoutGlobalScope(TenantScope::class)
            ->where('id', $queue->queue_session_id)
            ->where('store_id', $queue->store_id)
            ->first();

        if ($session === null) {
            return null;
        }

        $order = Order::withoutGlobalScope(TenantScope::class)
            ->where('store_id', $queue->store_id)
            ->where('queue_id', $queue->id)
            ->first();
        if ($order !== null) {
            $order->setRelation('items', OrderItem::withoutGlobalScope(TenantScope::class)
                ->where('order_id', $order->id)
                ->orderBy('id')
                ->get());
        }

        $waitingAhead = Queue::withoutGlobalScope(TenantScope::class)
            ->where('store_id', $queue->store_id)
            ->where('queue_session_id', $queue->queue_session_id)
            ->where('status', 'waiting')
            ->where('queue_number', '<', $queue->queue_number)
            ->count();

        $isSessionActive = $session->status === 'active';

        $estimatedWaitMinutes = $isSessionActive && $queue->status === 'waiting'
            ? $waitingAhead * (int) $store->avg_service_time
            : 0;

        $queueList = Queue::withoutGlobalScope(TenantScope::class)
            ->where('store_id', $queue->store_id)
            ->where('queue_session_id', $queue->queue_session_id)
            ->whereIn('status', ['waiting', 'called', 'in_service', 'skipped'])
            ->orderBy('queue_number')
            ->select(['id', 'queue_number', 'formatted_number', 'status'])
            ->limit(50)
            ->get();

        return [
            'queue' => $queue,
            'order' => $order,
            'session' => $session,
            'store' => $store,
            'waiting_ahead' => $waitingAhead,
            'estimated_wait_minutes' => $estimatedWaitMinutes,
            'is_session_active' => $isSessionActive,
            'queue_list' => $queueList,
        ];
    }

    /**
     * Cancel a customer queue by access token. Returns null when the token is
     * unknown or the owning store has been soft-deleted. Throws when the queue
     * cannot be cancelled according to the existing status transition rules.
     */
    public function cancel(string $accessToken): ?array
    {
        if (! preg_match('/^[A-Za-z0-9]{40}$/', $accessToken)) {
            return null;
        }

        $queue = Queue::withoutGlobalScope(TenantScope::class)
            ->where('access_token_hash', hash('sha256', $accessToken))
            ->first();

        if ($queue === null) {
            return null;
        }

        $store = Store::query()->whereKey($queue->store_id)->first();

        if ($store === null) {
            return null;
        }

        $session = QueueSession::withoutGlobalScope(TenantScope::class)
            ->where('id', $queue->queue_session_id)
            ->where('store_id', $queue->store_id)
            ->first();

        if ($session === null) {
            return null;
        }

        DB::transaction(function () use ($queue): void {
            $lockedQueue = Queue::withoutGlobalScope(TenantScope::class)
                ->whereKey($queue->id)
                ->lockForUpdate()
                ->firstOrFail();

            if (! in_array($lockedQueue->status, ['waiting', 'called'], true)) {
                throw new ConflictHttpException('Transisi status antrean tidak diperbolehkan.');
            }

            $previousStatus = (string) $lockedQueue->status;
            $now = now();

            $lockedQueue->status = 'cancelled';
            $lockedQueue->cancelled_at = $now;
            $lockedQueue->save();

            DB::table('queue_status_histories')->insert([
                'queue_id' => $lockedQueue->id,
                'previous_status' => $previousStatus,
                'new_status' => 'cancelled',
                'changed_by_user_id' => null,
                'notes' => 'Customer cancelled queue',
                'created_at' => $now,
            ]);
        });

        QueueChanged::dispatchForStore($store, 'queue.cancelled');

        return $this->track($accessToken);
    }
}
