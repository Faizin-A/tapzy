<?php

namespace Tests\Feature\Customer;

use App\Models\NfcCard;
use App\Models\Queue;
use App\Models\Store;
use App\Models\User;
use App\Services\Customer\CustomerQueueCreationService;
use App\Services\Merchant\QueueManagementService;
use App\Support\TenantContext;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Tests\TestCase;

class CustomerQueueLifecycleSqliteTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        $connection = DB::connection();
        $this->assertSame('sqlite', $connection->getDriverName());
        $this->assertSame(':memory:', $connection->getDatabaseName());
        config(['queue.default' => 'sync', 'broadcasting.default' => 'null']);

        Schema::create('stores', function (Blueprint $table): void {
            $table->id();
            $table->string('name');
            $table->string('slug')->unique();
            $table->string('description')->nullable();
            $table->string('phone')->nullable();
            $table->string('address')->nullable();
            $table->string('google_maps_url')->nullable();
            $table->unsignedInteger('avg_service_time')->default(10);
            $table->string('queue_prefix')->default('A');
            $table->string('ordering_mode')->default('queue_and_order');
            $table->boolean('is_active')->default(true);
            $table->dateTime('expires_at');
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::create('users', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('store_id')->nullable();
            $table->string('name');
            $table->string('email')->unique();
            $table->string('password');
            $table->string('role');
            $table->unsignedBigInteger('session_generation')->default(1);
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::create('nfc_cards', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('store_id');
            $table->string('card_uid')->unique();
            $table->char('public_token_hash', 64)->unique();
            $table->text('public_token_encrypted')->nullable();
            $table->string('label');
            $table->string('type')->default('table');
            $table->boolean('is_active')->default(true);
            $table->timestamp('last_used_at')->nullable();
            $table->timestamp('activated_at')->nullable();
            $table->timestamp('deactivated_at')->nullable();
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::create('queue_sessions', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('store_id');
            $table->string('session_code');
            $table->date('session_date');
            $table->unsignedInteger('last_queue_number')->default(0);
            $table->string('status')->default('active');
            $table->timestamp('opened_at')->nullable();
            $table->timestamp('closed_at')->nullable();
            $table->timestamps();
        });

        Schema::create('queues', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('store_id');
            $table->unsignedBigInteger('queue_session_id');
            $table->unsignedBigInteger('nfc_card_id')->nullable();
            $table->unsignedInteger('queue_number');
            $table->string('formatted_number');
            $table->string('customer_name')->nullable();
            $table->string('customer_phone')->nullable();
            $table->string('source')->default('nfc');
            $table->char('access_token_hash', 64)->unique();
            $table->text('access_token_ciphertext')->nullable();
            $table->string('status')->default('waiting');
            $table->timestamp('called_at')->nullable();
            $table->timestamp('served_at')->nullable();
            $table->timestamp('completed_at')->nullable();
            $table->timestamp('cancelled_at')->nullable();
            $table->text('notes')->nullable();
            $table->char('idempotency_key_hash', 64)->nullable();
            $table->char('request_payload_hash', 64)->nullable();
            $table->timestamps();
            $table->unique(['queue_session_id', 'queue_number']);
            $table->unique(['store_id', 'idempotency_key_hash']);
        });

        Schema::create('queue_status_histories', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('queue_id');
            $table->string('previous_status')->nullable();
            $table->string('new_status');
            $table->unsignedBigInteger('changed_by_user_id')->nullable();
            $table->string('notes')->nullable();
            $table->timestamp('created_at')->useCurrent();
        });

        Schema::create('orders', function (Blueprint $table): void {
            $table->id();
            $table->string('order_code')->nullable();
            $table->unsignedBigInteger('store_id');
            $table->unsignedBigInteger('queue_id')->nullable();
            $table->string('status');
            $table->string('payment_status')->default('unpaid');
            $table->timestamp('paid_at')->nullable();
            $table->timestamp('completed_at')->nullable();
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::create('order_items', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('order_id');
            $table->unsignedBigInteger('product_id')->nullable();
            $table->string('product_name_snapshot')->default('');
            $table->decimal('unit_price_snapshot', 12, 2)->default(0);
            $table->unsignedInteger('quantity')->default(1);
            $table->decimal('subtotal', 12, 2)->default(0);
            $table->text('notes')->nullable();
            $table->timestamps();
        });
    }

    protected function tearDown(): void
    {
        app(TenantContext::class)->clear();
        parent::tearDown();
    }

    public function test_customer_can_take_a_new_queue_after_merchant_completes_previous_queue(): void
    {
        Event::fake();

        $store = Store::query()->create([
            'name' => 'SQLite Queue Lifecycle',
            'slug' => 'sqlite-queue-lifecycle',
            'queue_prefix' => 'T',
            'ordering_mode' => 'queue_and_order',
            'is_active' => true,
            'expires_at' => now()->addYear(),
        ]);
        $merchantId = DB::table('users')->insertGetId([
            'store_id' => $store->id,
            'name' => 'Test Merchant',
            'email' => 'merchant-'.Str::lower(Str::random(8)).'@example.test',
            'password' => 'not-used',
            'role' => 'merchant',
            'session_generation' => 1,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $merchant = User::query()->findOrFail($merchantId);
        $cardId = DB::table('nfc_cards')->insertGetId([
            'store_id' => $store->id,
            'card_uid' => 'TEST-'.Str::upper(Str::random(8)),
            'public_token_hash' => hash('sha256', Str::random(40)),
            'label' => 'SQLite test card',
            'type' => 'table',
            'is_active' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $card = NfcCard::withoutGlobalScopes()->findOrFail($cardId);
        DB::table('queue_sessions')->insert([
            'store_id' => $store->id,
            'session_code' => 'SQLITE-TEST',
            'session_date' => now()->toDateString(),
            'last_queue_number' => 0,
            'status' => 'active',
            'opened_at' => now(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $creation = app(CustomerQueueCreationService::class);
        $first = $creation->create($store, $card, ['customer_name' => 'Customer'], (string) Str::uuid());
        $firstId = $first['queue']->id;
        $orderId = DB::table('orders')->insertGetId([
            'order_code' => 'SQLITE-ORDER-1',
            'store_id' => $store->id,
            'queue_id' => $firstId,
            'status' => 'ready',
            'payment_status' => 'paid',
            'paid_at' => now(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $tenant = app(TenantContext::class);
        $tenant->setMerchantStore($merchant, $store);
        $queueManagement = app(QueueManagementService::class);
        $queueManagement->call($store, $first['queue']);
        $queueManagement->start($store, $first['queue']);
        $queueManagement->complete($store, $first['queue']);
        $tenant->clear();

        $completedFirst = Queue::withoutGlobalScopes()->findOrFail($firstId);
        $this->assertSame('completed', $completedFirst->status);
        $this->assertSame('completed', DB::table('orders')->where('id', $orderId)->value('status'));

        $secondKey = (string) Str::uuid();
        $second = $creation->create($store, $card, ['customer_name' => 'Customer'], $secondKey);
        $this->assertNotSame($firstId, $second['queue']->id);
        $this->assertNotSame($first['access_token'], $second['access_token']);
        $this->assertSame(2, $second['queue']->queue_number);
        $this->assertSame('waiting', $second['queue']->status);
        $this->assertSame('completed', Queue::withoutGlobalScopes()->findOrFail($firstId)->status);
        $this->assertSame(2, Queue::withoutGlobalScopes()->count());
        $this->assertSame(3, DB::table('queue_status_histories')->where('queue_id', $firstId)->count());
        $this->assertTrue(DB::table('orders')->where('id', $orderId)->exists());

        $replay = $creation->create($store, $card, ['customer_name' => 'Customer'], $secondKey);
        $this->assertTrue($replay['is_replay']);
        $this->assertSame($second['queue']->id, $replay['queue']->id);
        $this->assertSame($second['access_token'], $replay['access_token']);
        $this->assertSame(2, Queue::withoutGlobalScopes()->count());
    }
}
