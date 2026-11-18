<?php

namespace Tests\Unit\Events;

use App\Events\QueueChanged;
use Illuminate\Broadcasting\Channel;
use Illuminate\Broadcasting\BroadcastEvent;
use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

class QueueChangedTest extends TestCase
{
    public function test_event_targets_private_merchant_and_public_customer_hash_channels(): void
    {
        $hash = str_repeat('a', 64);
        $event = new QueueChanged(42, 'queue.called', $hash, '2026-11-14T12:00:00+00:00');

        $channels = $event->broadcastOn();

        $this->assertCount(2, $channels);
        $this->assertInstanceOf(PrivateChannel::class, $channels[0]);
        $this->assertSame('private-stores.42.queues', $channels[0]->name);
        $this->assertInstanceOf(Channel::class, $channels[1]);
        $this->assertSame('public-stores.'.$hash.'.queue-updates', $channels[1]->name);
    }

    public function test_customer_payload_contains_only_invalidation_metadata(): void
    {
        $event = new QueueChanged(42, 'queue_session.reset', str_repeat('b', 64), '2026-11-14T12:00:00+00:00');

        $this->assertSame([
            'type' => 'queue.changed',
            'reason' => 'queue_session.reset',
            'occurred_at' => '2026-11-14T12:00:00+00:00',
        ], $event->broadcastWith());
        $this->assertArrayNotHasKey('store_id', $event->broadcastWith());
        $this->assertArrayNotHasKey('public_token_hash', $event->broadcastWith());
        $this->assertArrayNotHasKey('access_token', $event->broadcastWith());
        $this->assertArrayNotHasKey('customer_name', $event->broadcastWith());
    }

    public function test_missing_operational_card_keeps_only_merchant_channel(): void
    {
        $event = new QueueChanged(42, 'queue_session.closed');

        $channels = $event->broadcastOn();

        $this->assertCount(1, $channels);
        $this->assertSame('private-stores.42.queues', $channels[0]->name);
    }

    public function test_event_broadcast_job_is_deferred_until_transaction_commit(): void
    {
        Queue::fake();
        DB::beginTransaction();

        event(new QueueChanged(42, 'queue.called'));

        Queue::assertNothingPushed();

        DB::commit();

        Queue::assertPushed(BroadcastEvent::class);
    }

    public function test_event_broadcast_job_is_not_queued_when_transaction_rolls_back(): void
    {
        Queue::fake();
        DB::beginTransaction();

        event(new QueueChanged(42, 'queue.called'));
        DB::rollBack();

        Queue::assertNothingPushed();
    }
}
