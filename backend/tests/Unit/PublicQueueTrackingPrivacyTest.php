<?php

namespace Tests\Unit;

use App\Http\Resources\PublicCustomer\PublicQueueTrackingResource;
use App\Models\Queue;
use App\Models\QueueSession;
use App\Models\Store;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Tests\TestCase;

class PublicQueueTrackingPrivacyTest extends TestCase
{
    public function test_tracking_queue_list_only_includes_name_for_the_ticket_owner(): void
    {
        $queue = (new Queue)->forceFill([
            'id' => 20,
            'queue_number' => 2,
            'formatted_number' => 'A-002',
            'customer_name' => 'Nama Pemilik Token',
            'status' => 'waiting',
        ]);
        $session = (new QueueSession)->forceFill([
            'session_code' => 'SESSION-1',
            'session_date' => now(),
        ]);
        $store = (new Store)->forceFill([
            'name' => 'Toko Audit',
            'queue_prefix' => 'A',
        ]);
        $queueList = new Collection([
            (object) ['id' => 19, 'formatted_number' => 'A-001', 'status' => 'waiting'],
            (object) ['id' => 20, 'formatted_number' => 'A-002', 'status' => 'waiting'],
        ]);

        $resource = new PublicQueueTrackingResource([
            'queue' => $queue,
            'order' => null,
            'session' => $session,
            'store' => $store,
            'queue_list' => $queueList,
            'waiting_ahead' => 1,
            'estimated_wait_minutes' => 5,
            'is_session_active' => true,
        ]);

        $data = $resource->toArray(Request::create('/api/v1/public/queues/token'));

        self::assertSame('A-001', $data['queue_list'][0]['formatted_number']);
        self::assertNull($data['queue_list'][0]['customer_name']);
        self::assertSame('Nama Pemilik Token', $data['queue_list'][1]['customer_name']);
        self::assertSame('waiting', $data['queue_list'][0]['status']);
    }
}
