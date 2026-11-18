<?php

namespace App\Events;

use App\Models\NfcCard;
use App\Models\Store;
use Illuminate\Broadcasting\Channel;
use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Broadcasting\InteractsWithSockets;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Broadcasting\ShouldBroadcast;
use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;
use Throwable;

class QueueChanged implements ShouldBroadcast, ShouldDispatchAfterCommit
{
    use Dispatchable, InteractsWithSockets, Queueable, SerializesModels;

    private readonly int $storeId;

    private readonly string $reason;

    private readonly string $occurredAt;

    private readonly ?string $publicTokenHash;

    public function __construct(
        int $storeId,
        string $reason,
        ?string $publicTokenHash = null,
        ?string $occurredAt = null,
    ) {
        $this->storeId = $storeId;
        $this->reason = $reason;
        $this->occurredAt = $occurredAt ?? now()->toIso8601String();
        $this->publicTokenHash = $publicTokenHash;
    }

    public static function forStore(Store $store, string $reason): self
    {
        $storeId = (int) $store->getKey();
        $publicTokenHash = null;

        try {
            if ($store->isOperational()) {
                $card = NfcCard::withoutGlobalScopes()
                    ->where('store_id', $storeId)
                    ->whereNull('deleted_at')
                    ->where('is_active', true)
                    ->first(['public_token_hash']);

                $publicTokenHash = $card?->public_token_hash;
            }
        } catch (Throwable) {
            // A customer channel is optional; never fail a committed queue
            // operation because its invalidation target cannot be resolved.
        }

        return new self($storeId, $reason, $publicTokenHash);
    }

    public static function dispatchForStore(Store $store, string $reason): void
    {
        event(self::forStore($store, $reason));
    }

    /**
     * @return array<int, Channel>
     */
    public function broadcastOn(): array
    {
        $channels = [
            new PrivateChannel('stores.'.$this->storeId.'.queues'),
        ];

        if ($this->publicTokenHash !== null) {
            $channels[] = new Channel(
                'public-stores.'.$this->publicTokenHash.'.queue-updates'
            );
        }

        return $channels;
    }

    public function broadcastAs(): string
    {
        return 'queue.changed';
    }

    /**
     * The same intentionally minimal payload is safe for both channels.
     *
     * @return array{type: string, reason: string, occurred_at: string}
     */
    public function broadcastWith(): array
    {
        return [
            'type' => 'queue.changed',
            'reason' => $this->reason,
            'occurred_at' => $this->occurredAt,
        ];
    }
}
