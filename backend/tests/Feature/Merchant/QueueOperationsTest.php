<?php

namespace Tests\Feature\Merchant;

use App\Events\QueueChanged;
use App\Models\Store;
use App\Models\User;
use App\Services\Merchant\QueueManagementService;
use App\Support\TenantContext;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;
use Tests\Support\InteractsWithPrefixedMySqlDatabase;
use Tests\TestCase;
use Throwable;

class QueueOperationsTest extends TestCase
{
    use InteractsWithPrefixedMySqlDatabase;

    private array $migrations = [];

    private const TABLES = [
        'order_items', 'queue_status_histories', 'orders', 'queues', 'queue_sessions', 'nfc_cards',
        'store_subscriptions', 'audit_logs', 'users', 'stores', 'products',
        'sessions', 'password_reset_tokens',
    ];

    protected function setUp(): void
    {
        parent::setUp();
        config(['app.key' => 'base64:YWFhYWFhYWFhYWFhYWFhYWFhYWFhYWFhYWFhYWFhYWE=', 'session.driver' => 'array']);
        $this->setUpPrefixedMySqlDatabase('qop');

        foreach ([
            '0001_01_01_000000_create_users_table.php',
            '2026_11_06_000000_create_stores_table.php',
        ] as $path) {
            $migration = require database_path('migrations/'.$path);
            $migration->up();
            $this->migrations[] = $migration;
        }

        $this->addTenantColumnsWithPrefixedForeignKey();

        foreach ([
            '2026_11_06_000002_create_nfc_cards_table.php',
            '2026_11_15_000001_add_encrypted_public_token_to_nfc_cards.php',
            '2026_11_06_000003_create_queue_sessions_table.php',
            '2026_11_06_000004_create_queues_table.php',
            '2026_11_06_000005_create_products_table.php',
            '2026_11_06_000006_create_orders_table.php',
            '2026_11_06_000007_create_order_items_table.php',
            '2026_11_06_000008_create_queue_status_histories_table.php',
            '2026_11_06_000009_create_audit_logs_table.php',
            '2026_11_06_000010_add_session_generation_to_users_table.php',
            '2026_11_07_000000_add_expires_at_to_stores_table.php',
            '2026_12_02_000000_add_payment_tracking_to_orders_table.php',
        ] as $path) {
            $migration = require database_path('migrations/'.$path);
            $migration->up();
            $this->migrations[] = $migration;
        }
        $this->createStoreSubscriptionsTable();
    }

    protected function tearDown(): void
    {
        foreach (array_reverse($this->migrations) as $migration) {
            try {
                $migration->down();
            } catch (Throwable) {
                // The prefixed connection is discarded below.
            }
        }
        $this->tearDownPrefixedMySqlDatabase(self::TABLES);
        parent::tearDown();
    }

    public function test_merchant_can_list_and_transition_queue_with_order_completion(): void
    {
        Event::fake();
        [$store, $merchant] = $this->merchantFixture('operations');
        $sessionId = $this->insertSession($store->id);
        $queueId = $this->insertQueue($store->id, $sessionId, 1, 'waiting');
        DB::table('orders')->insert([
            'order_code' => 'ORD-OPERATIONS',
            'store_id' => $store->id,
            'queue_id' => $queueId,
            'total_items' => 1,
            'total_price' => 25000,
            'status' => 'ready',
            'payment_status' => 'paid',
            'paid_at' => now(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->merchantRequest($merchant)->getJson('/api/v1/merchant/queues')
            ->assertOk()
            ->assertJsonPath('data.0.id', $queueId)
            ->assertJsonPath('data.0.status', 'waiting')
            ->assertJsonPath('data.0.has_order', true);

        $this->merchantRequest($merchant)->postJson('/api/v1/merchant/queues/next/call')
            ->assertOk()->assertJsonPath('data.status', 'in_service');
        $this->merchantRequest($merchant)->postJson("/api/v1/merchant/queues/{$queueId}/start")
            ->assertOk()->assertJsonPath('data.status', 'in_service');
        $this->merchantRequest($merchant)->postJson("/api/v1/merchant/queues/{$queueId}/complete")
            ->assertOk()->assertJsonPath('data.status', 'completed');

        $this->assertSame('completed', DB::table('orders')->where('queue_id', $queueId)->value('status'));
        $this->assertSame(2, DB::table('queue_status_histories')->where('queue_id', $queueId)->count());
        Event::assertDispatchedTimes(QueueChanged::class, 3);
    }

    public function test_skip_and_cancel_apply_the_existing_transitions(): void
    {
        Event::fake();
        [$store, $merchant] = $this->merchantFixture('skip-cancel');
        $sessionId = $this->insertSession($store->id);
        $skipQueueId = $this->insertQueue($store->id, $sessionId, 1, 'called');
        $cancelQueueId = $this->insertQueue($store->id, $sessionId, 2, 'called');

        $this->merchantRequest($merchant)->postJson("/api/v1/merchant/queues/{$skipQueueId}/skip")
            ->assertOk()->assertJsonPath('data.status', 'skipped');
        $this->merchantRequest($merchant)->postJson("/api/v1/merchant/queues/{$skipQueueId}/call")
            ->assertOk()->assertJsonPath('data.status', 'in_service');
        $this->merchantRequest($merchant)->postJson("/api/v1/merchant/queues/{$cancelQueueId}/cancel")
            ->assertOk()->assertJsonPath('data.status', 'cancelled');

        $this->assertSame('in_service', DB::table('queues')->where('id', $skipQueueId)->value('status'));
        $this->assertSame('cancelled', DB::table('queues')->where('id', $cancelQueueId)->value('status'));
        $this->assertSame(2, DB::table('queue_status_histories')->where('queue_id', $skipQueueId)->count());
        $this->assertSame(1, DB::table('queue_status_histories')->where('queue_id', $cancelQueueId)->count());
        Event::assertDispatchedTimes(QueueChanged::class, 3);
    }

    public function test_queue_detail_includes_order_items_and_stays_tenant_scoped(): void
    {
        [$store, $merchant] = $this->merchantFixture('detail-items');
        [$otherStore, $otherMerchant] = $this->merchantFixture('detail-other');
        $sessionId = $this->insertSession($store->id);
        $queueId = $this->insertQueue($store->id, $sessionId, 1, 'called');
        $otherSessionId = $this->insertSession($otherStore->id);
        $otherQueueId = $this->insertQueue($otherStore->id, $otherSessionId, 1, 'waiting');

        $productId = DB::table('products')->insertGetId([
            'store_id' => $store->id,
            'name' => 'Dimsum Spesial',
            'price' => 5000,
            'is_active' => true,
            'is_available' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $orderId = DB::table('orders')->insertGetId([
            'order_code' => 'ORD-DETAIL-ITEMS',
            'store_id' => $store->id,
            'queue_id' => $queueId,
            'customer_name' => 'Budi',
            'total_items' => 4,
            'subtotal' => 20000,
            'total_price' => 20000,
            'status' => 'pending',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        DB::table('order_items')->insert([
            'order_id' => $orderId,
            'product_id' => $productId,
            'product_name_snapshot' => 'Dimsum Spesial',
            'unit_price_snapshot' => 5000,
            'quantity' => 4,
            'subtotal' => 20000,
            'notes' => 'Tanpa saus',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->merchantRequest($merchant)->getJson("/api/v1/merchant/queues/{$queueId}")
            ->assertOk()
            ->assertJsonPath('data.order.items.0.product_name', 'Dimsum Spesial')
            ->assertJsonPath('data.order.items.0.unit_price', '5000.00')
            ->assertJsonPath('data.order.items.0.quantity', 4)
            ->assertJsonPath('data.order.items.0.subtotal', '20000.00')
            ->assertJsonPath('data.order.items.0.notes', 'Tanpa saus');

        $this->merchantRequest($otherMerchant)->getJson("/api/v1/merchant/queues/{$queueId}")
            ->assertNotFound();
        $this->merchantRequest($merchant)->getJson("/api/v1/merchant/queues/{$otherQueueId}")
            ->assertNotFound();
    }

    public function test_queue_operations_are_tenant_scoped_and_invalid_transitions_are_rejected(): void
    {
        [$storeA, $merchantA] = $this->merchantFixture('tenant-a');
        [$storeB, $merchantB] = $this->merchantFixture('tenant-b');
        $sessionB = $this->insertSession($storeB->id);
        $queueB = $this->insertQueue($storeB->id, $sessionB, 1, 'waiting');

        $this->merchantRequest($merchantA)->getJson('/api/v1/merchant/queues')
            ->assertOk()->assertJsonCount(0, 'data');
        $this->merchantRequest($merchantA)->getJson("/api/v1/merchant/queues/{$queueB}")
            ->assertNotFound();
        $this->merchantRequest($merchantA)->postJson("/api/v1/merchant/queues/{$queueB}/cancel")
            ->assertNotFound();

        $sessionA = $this->insertSession($storeA->id);
        $queueA = $this->insertQueue($storeA->id, $sessionA, 1, 'waiting');
        $this->merchantRequest($merchantA)->postJson("/api/v1/merchant/queues/{$queueA}/complete")
            ->assertConflict();
        $this->merchantRequest($merchantA)->postJson("/api/v1/merchant/queues/{$queueA}/cancel")
            ->assertOk()->assertJsonPath('data.status', 'cancelled');
        $this->assertSame(0, DB::table('queue_status_histories')->where('queue_id', $queueB)->count());
    }

    public function test_only_one_queue_can_be_in_service_and_cancelled_order_rolls_back_completion(): void
    {
        [$store, $merchant] = $this->merchantFixture('single-service');
        $sessionId = $this->insertSession($store->id);
        $first = $this->insertQueue($store->id, $sessionId, 1, 'called');
        $second = $this->insertQueue($store->id, $sessionId, 2, 'called');

        $this->merchantRequest($merchant)->postJson("/api/v1/merchant/queues/{$first}/start")->assertOk();
        $this->merchantRequest($merchant)->postJson("/api/v1/merchant/queues/{$second}/start")->assertConflict();

        DB::table('orders')->insert([
            'order_code' => 'ORD-CANCELLED',
            'store_id' => $store->id,
            'queue_id' => $first,
            'status' => 'cancelled',
            'payment_status' => 'paid',
            'paid_at' => now(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $beforeHistory = DB::table('queue_status_histories')->where('queue_id', $first)->count();
        $this->merchantRequest($merchant)->postJson("/api/v1/merchant/queues/{$first}/complete")->assertConflict();
        $this->assertSame('in_service', DB::table('queues')->where('id', $first)->value('status'));
        $this->assertSame($beforeHistory, DB::table('queue_status_histories')->where('queue_id', $first)->count());
    }

    public function test_concurrent_next_call_allows_only_one_in_service_queue(): void
    {
        if (! function_exists('pcntl_fork')
            || ! function_exists('pcntl_waitpid')
            || ! function_exists('posix_kill')
            || ! defined('SIGTERM')
            || ! function_exists('stream_socket_pair')) {
            $this->markTestSkipped('Process and socket support is required for a real concurrency check.');
        }

        [$store, $merchant] = $this->merchantFixture('concurrency');
        $sessionId = $this->insertSession($store->id);
        $firstId = $this->insertQueue($store->id, $sessionId, 1, 'waiting');
        $secondId = $this->insertQueue($store->id, $sessionId, 2, 'waiting');
        $connectionName = (string) config('database.default');
        $channels = [];
        $children = [];

        try {
            for ($index = 0; $index < 2; $index++) {
                $pair = stream_socket_pair(STREAM_PF_UNIX, STREAM_SOCK_STREAM, 0);
                $pid = pcntl_fork();
                if ($pid === 0) {
                    fclose($pair[0]);
                    $this->runNextCallWorker($pair[1], $connectionName, $store->id, $merchant->id);
                    exit(0);
                }
                fclose($pair[1]);
                $children[$pid] = true;
                $channels[$pid] = $pair[0];
            }

            foreach ($channels as $channel) {
                fwrite($channel, "go\n");
            }
            $results = [];
            foreach ($channels as $pid => $channel) {
                stream_set_timeout($channel, 15);
                $line = fgets($channel);
                $this->assertIsString($line, "Concurrency worker {$pid} did not return.");
                $results[] = json_decode($line, true, 512, JSON_THROW_ON_ERROR);
            }
            foreach (array_keys($children) as $pid) {
                $status = 0;
                $this->assertSame($pid, pcntl_waitpid($pid, $status));
                unset($children[$pid]);
            }

            $succeeded = array_values(array_filter($results, fn (array $result): bool => isset($result['queue_id'])));
            $conflicts = array_values(array_filter($results, fn (array $result): bool => isset($result['error'])));

            $this->assertCount(1, $succeeded);
            $this->assertCount(1, $conflicts);
            $this->assertSame($firstId, $succeeded[0]['queue_id']);
            $this->assertSame(ConflictHttpException::class, $conflicts[0]['error']);
            $this->assertSame('Masih ada antrean lain yang sedang dilayani.', $conflicts[0]['message']);
            $this->assertSame(1, DB::table('queues')->where('store_id', $store->id)->where('status', 'in_service')->count());
            $this->assertSame('in_service', DB::table('queues')->where('id', $firstId)->value('status'));
            $this->assertSame('waiting', DB::table('queues')->where('id', $secondId)->value('status'));
            $this->assertSame(1, DB::table('queue_status_histories')->whereIn('queue_id', [$firstId, $secondId])->count());
        } finally {
            foreach ($channels as $channel) {
                if (is_resource($channel)) {
                    fclose($channel);
                }
            }
            foreach (array_keys($children) as $pid) {
                posix_kill($pid, SIGTERM);
                pcntl_waitpid($pid, $status);
            }
        }
    }

    private function runNextCallWorker($channel, string $connectionName, int $storeId, int $merchantId): void
    {
        if (fgets($channel) !== "go\n") {
            fwrite($channel, json_encode(['error' => 'Concurrency barrier failed'])."\n");
            exit(1);
        }

        try {
            DB::purge($connectionName);
            DB::setDefaultConnection($connectionName);
            $store = Store::withoutGlobalScopes()->findOrFail($storeId);
            $merchant = User::findOrFail($merchantId);
            app(TenantContext::class)->setMerchantStore($merchant, $store);
            $queue = app(QueueManagementService::class)->callNext($store);
            fwrite($channel, json_encode(['queue_id' => $queue->id], JSON_THROW_ON_ERROR)."\n");
            fclose($channel);
            exit(0);
        } catch (Throwable $exception) {
            fwrite($channel, json_encode(['error' => get_class($exception), 'message' => $exception->getMessage()], JSON_THROW_ON_ERROR)."\n");
            fclose($channel);
            exit(1);
        }
    }

    private function addTenantColumnsWithPrefixedForeignKey(): void
    {
        $foreignKeyName = DB::getTablePrefix().'users_store_id_foreign';
        $migration = new class($foreignKeyName) extends Migration
        {
            public function __construct(private readonly string $foreignKeyName) {}

            public function up(): void
            {
                Schema::table('users', function (Blueprint $table): void {
                    $table->string('name', 150)->change();
                    $table->enum('role', ['super_admin', 'merchant'])->default('merchant');
                    $table->string('activation_status', 32)->default('active');
                    $table->unsignedBigInteger('store_id')->nullable();
                    $table->softDeletes();
                    $table->index('role');
                    $table->index('store_id');
                    $table->index('deleted_at');
                });
                Schema::table('users', function (Blueprint $table): void {
                    $table->foreign('store_id', $this->foreignKeyName)->references('id')->on('stores')->restrictOnDelete()->cascadeOnUpdate();
                });
            }

            public function down(): void
            {
                if (! Schema::hasTable('users')) {
                    return;
                }
                if (Schema::hasColumn('users', 'store_id')) {
                    Schema::table('users', fn (Blueprint $table) => $table->dropForeign($this->foreignKeyName));
                }
                Schema::table('users', function (Blueprint $table): void {
                    foreach (['role', 'store_id', 'deleted_at'] as $column) {
                        if (Schema::hasColumn('users', $column)) {
                            $table->dropColumn($column);
                        }
                    }
                });
            }
        };
        $migration->up();
        $this->migrations[] = $migration;
    }

    private function merchantRequest(User $merchant): static
    {
        Auth::forgetGuards();

        return $this->withHeaders(['Origin' => 'http://localhost:3000', 'Referer' => 'http://localhost:3000/'])
            ->withSession(['auth_session_generation' => 1])
            ->actingAs($merchant, 'web');
    }

    private function merchantFixture(string $suffix): array
    {
        $store = Store::create(['name' => 'Store '.$suffix, 'slug' => 'store-'.$suffix.'-'.Str::lower(Str::random(6)), 'is_active' => true, 'expires_at' => now()->addYear()]);
        DB::table('store_subscriptions')->insert([
            'store_id' => $store->id,
            'plan_id' => null,
            'status' => 'active',
            'is_current' => true,
            'current_period_start' => now()->subDay(),
            'current_period_end' => now()->addYear(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $id = DB::table('users')->insertGetId(['name' => 'Merchant', 'email' => $suffix.'-'.Str::lower(Str::random(8)).'@example.test', 'password' => 'irrelevant', 'role' => 'merchant', 'store_id' => $store->id, 'session_generation' => 1, 'created_at' => now(), 'updated_at' => now()]);

        return [$store, User::findOrFail($id)];
    }

    private function insertSession(int $storeId): int
    {
        return DB::table('queue_sessions')->insertGetId(['store_id' => $storeId, 'session_code' => 'S-'.Str::upper(Str::random(10)), 'session_date' => now()->toDateString(), 'last_queue_number' => 0, 'status' => 'active', 'opened_at' => now(), 'created_at' => now(), 'updated_at' => now()]);
    }

    private function insertQueue(int $storeId, int $sessionId, int $number, string $status): int
    {
        return DB::table('queues')->insertGetId(['store_id' => $storeId, 'queue_session_id' => $sessionId, 'queue_number' => $number, 'formatted_number' => 'A-'.str_pad((string) $number, 3, '0', STR_PAD_LEFT), 'source' => 'manual', 'access_token_hash' => hash('sha256', Str::random(40)), 'status' => $status, 'called_at' => in_array($status, ['called', 'in_service'], true) ? now() : null, 'served_at' => $status === 'in_service' ? now() : null, 'created_at' => now(), 'updated_at' => now()]);
    }

    private function createStoreSubscriptionsTable(): void
    {
        Schema::create('store_subscriptions', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('store_id');
            $table->unsignedBigInteger('plan_id')->nullable();
            $table->string('status')->default('active');
            $table->boolean('is_current')->nullable();
            $table->timestamp('trial_ends_at')->nullable();
            $table->timestamp('current_period_start')->nullable();
            $table->timestamp('current_period_end')->nullable();
            $table->timestamp('cancelled_at')->nullable();
            $table->timestamp('suspended_at')->nullable();
            $table->string('suspended_reason')->nullable();
            $table->unsignedBigInteger('granted_by_user_id')->nullable();
            $table->timestamps();
            $table->unique(['store_id', 'is_current'], 'uq_sub_current');
            $table->index(['store_id', 'status'], 'idx_sub_status');
            $table->foreign('store_id', 'fk_qop_sub_store')->references('id')->on('stores')->restrictOnDelete();
        });
    }
}
