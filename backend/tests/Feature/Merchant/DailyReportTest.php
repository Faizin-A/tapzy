<?php

namespace Tests\Feature\Merchant;

use App\Models\Store;
use App\Models\User;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\Support\InteractsWithPrefixedMySqlDatabase;
use Tests\TestCase;

class DailyReportTest extends TestCase
{
    use InteractsWithPrefixedMySqlDatabase;

    private const TABLES = ['order_items', 'orders', 'queues', 'queue_sessions', 'store_subscriptions', 'users', 'stores'];

    protected function setUp(): void
    {
        parent::setUp();
        config(['app.key' => 'base64:YWFhYWFhYWFhYWFhYWFhYWFhYWFhYWFhYWFhYWFhYWE=', 'session.driver' => 'array']);
        $this->setUpPrefixedMySqlDatabase('daily_report');
        foreach (self::TABLES as $table) {
            Schema::dropIfExists($table);
        }

        Schema::create('stores', function (Blueprint $table): void {
            $table->id();
            $table->string('name', 150);
            $table->string('slug', 150)->unique();
            $table->text('description')->nullable();
            $table->string('phone', 30)->nullable();
            $table->text('address')->nullable();
            $table->string('google_maps_url', 255)->nullable();
            $table->unsignedInteger('avg_service_time')->default(10);
            $table->string('queue_prefix', 5)->default('A');
            $table->enum('ordering_mode', ['queue_only', 'queue_and_order'])->default('queue_and_order');
            $table->boolean('is_active')->default(true);
            $table->dateTime('expires_at');
            $table->timestamps();
            $table->softDeletes();
        });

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
            $table->foreign('store_id', 'fk_dr_sub_store')->references('id')->on('stores')->restrictOnDelete();
        });

        Schema::create('users', function (Blueprint $table): void {
            $table->id();
            $table->string('name');
            $table->string('email')->unique();
            $table->string('username')->nullable()->unique();
            $table->string('password');
            $table->string('role');
            $table->unsignedBigInteger('store_id')->nullable();
            $table->boolean('is_primary')->default(false);
            $table->unsignedBigInteger('session_generation')->default(1);
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::create('queue_sessions', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('store_id');
            $table->string('session_code');
            $table->date('session_date');
            $table->unsignedInteger('last_queue_number')->default(0);
            $table->string('status');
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
            $table->string('customer_phone', 30)->nullable();
            $table->string('source')->default('manual');
            $table->string('status');
            $table->text('notes')->nullable();
            $table->timestamp('called_at')->nullable();
            $table->timestamp('served_at')->nullable();
            $table->timestamp('completed_at')->nullable();
            $table->timestamp('cancelled_at')->nullable();
            $table->timestamps();
        });

        Schema::create('orders', function (Blueprint $table): void {
            $table->id();
            $table->string('order_code');
            $table->unsignedBigInteger('store_id');
            $table->unsignedBigInteger('queue_id')->nullable();
            $table->unsignedInteger('total_items')->default(1);
            $table->decimal('subtotal', 15, 2)->default(0);
            $table->decimal('tax_amount', 15, 2)->default(0);
            $table->decimal('discount_amount', 15, 2)->default(0);
            $table->decimal('total_price', 15, 2)->default(0);
            $table->string('status');
            $table->text('notes')->nullable();
            $table->timestamp('completed_at')->nullable();
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::create('order_items', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('order_id');
            $table->unsignedBigInteger('product_id')->nullable();
            $table->string('product_name_snapshot');
            $table->decimal('unit_price_snapshot', 15, 2)->default(0);
            $table->unsignedInteger('quantity')->default(1);
            $table->decimal('subtotal', 15, 2)->default(0);
            $table->string('notes', 255)->nullable();
            $table->timestamps();
        });
    }

    protected function tearDown(): void
    {
        $this->tearDownPrefixedMySqlDatabase(self::TABLES);
        parent::tearDown();
    }

    public function test_daily_report_scopes_queues_and_revenue_to_the_merchant_store_and_date(): void
    {
        [$store, $merchant] = $this->merchantFixture('report-own');
        $other = $this->storeFixture('report-other');
        $today = now()->toDateString();
        $yesterday = now()->subDay()->toDateString();

        $todaySession = $this->queueSession($store->id, 'OWN-TODAY', $today);
        $yesterdaySession = $this->queueSession($store->id, 'OWN-YESTERDAY', $yesterday);
        $otherSession = $this->queueSession($other->id, 'OTHER-TODAY', $today);

        $waiting = $this->queue($store->id, $todaySession, 1, 'A-001', 'Siti', 'waiting');
        $completed = $this->queue($store->id, $todaySession, 2, 'A-002', '=HYPERLINK("x")', 'completed');
        $cancelled = $this->queue($store->id, $todaySession, 3, 'A-003', 'Budi', 'cancelled');
        $oldCompleted = $this->queue($store->id, $yesterdaySession, 1, 'A-001', 'Lama', 'completed');
        $otherQueue = $this->queue($other->id, $otherSession, 1, 'B-001', 'Toko lain', 'completed');

        $this->order($store->id, $completed, 'ORD-TODAY', 'completed', '50000.00', now());
        $this->order($store->id, $cancelled, 'ORD-CANCELLED', 'cancelled', '99999.00', null);
        $this->order($store->id, $oldCompleted, 'ORD-YESTERDAY', 'completed', '20000.00', now()->subDay());
        $this->order($other->id, $otherQueue, 'ORD-OTHER', 'completed', '90000.00', now());

        $response = $this->merchantRequest($merchant)->getJson('/api/v1/merchant/reports/daily?date='.$today);

        $response->assertOk()
            ->assertJsonPath('data.date', $today)
            ->assertJsonPath('data.session_count', 1)
            ->assertJsonPath('data.total_queues', 3)
            ->assertJsonPath('data.completed_queues', 1)
            ->assertJsonPath('data.cancelled_queues', 1)
            ->assertJsonPath('data.active_queues', 1)
            ->assertJsonPath('data.completed_orders', 1)
            ->assertJsonPath('data.details.0.formatted_number', 'A-001')
            ->assertJsonMissing(['formatted_number' => 'B-001']);

        $this->assertSame(50000.0, (float) $response->json('data.revenue'));
        $this->assertSame(3, count($response->json('data.details')));
        $this->assertSame(50000.0, (float) $response->json('data.details.1.order_total'));

        $yesterdayResponse = $this->merchantRequest($merchant)->getJson('/api/v1/merchant/reports/daily?date='.$yesterday);
        $yesterdayResponse->assertOk()
            ->assertJsonPath('data.total_queues', 1)
            ->assertJsonPath('data.completed_orders', 1);
        $this->assertSame(20000.0, (float) $yesterdayResponse->json('data.revenue'));
        $this->assertNotSame($waiting, $completed);
    }

    public function test_report_export_returns_scoped_csv_and_sanitizes_formula_cells(): void
    {
        [$store, $merchant] = $this->merchantFixture('report-csv');
        $today = now()->toDateString();
        $session = $this->queueSession($store->id, 'CSV-SESSION', $today);
        $queue = $this->queue($store->id, $session, 1, 'A-001', '=SUM(1,1)', 'completed');
        $this->order($store->id, $queue, 'ORD-CSV', 'completed', '12500.00', now());

        $response = $this->merchantRequest($merchant)->get('/api/v1/merchant/reports/daily/export?date='.$today);

        $response->assertOk();
        $response->assertHeader('content-type', 'text/csv; charset=UTF-8');
        $response->assertDownload('rekap-harian-'.$today.'.csv');
        $csv = $response->streamedContent();

        $this->assertStringContainsString('Nomor Antrean', $csv);
        $this->assertStringContainsString('A-001', $csv);
        $this->assertStringContainsString("'=SUM(1,1)", $csv);
        $this->assertStringContainsString('12500.00', $csv);
        $this->assertStringNotContainsString('store_id', $csv);
    }

    public function test_report_rejects_invalid_dates_and_client_store_id(): void
    {
        [, $merchant] = $this->merchantFixture('report-validation');
        $today = now()->toDateString();

        $this->merchantRequest($merchant)
            ->getJson('/api/v1/merchant/reports/daily?date=bukan-tanggal')
            ->assertUnprocessable()
            ->assertJsonValidationErrors('date');

        $this->merchantRequest($merchant)
            ->getJson('/api/v1/merchant/reports/daily?date='.$today.'&store_id=999')
            ->assertUnprocessable()
            ->assertJsonValidationErrors('store_id');
    }

    public function test_report_requires_a_merchant_session(): void
    {
        $this->getJson('/api/v1/merchant/reports/daily')->assertUnauthorized();
        $this->getJson('/api/v1/merchant/reports/daily/export')->assertUnauthorized();
    }

    private function merchantRequest(User $merchant): static
    {
        Auth::forgetGuards();

        return $this->withHeaders(['Origin' => 'http://localhost:3000', 'Referer' => 'http://localhost:3000/'])
            ->withSession(['auth_session_generation' => 1])
            ->actingAs($merchant, 'web');
    }

    /** @return array{0: Store, 1: User} */
    private function merchantFixture(string $suffix): array
    {
        $store = $this->storeFixture($suffix);
        $id = DB::table('users')->insertGetId([
            'name' => 'Merchant',
            'email' => $suffix.'-'.bin2hex(random_bytes(4)).'@example.test',
            'password' => 'irrelevant',
            'role' => 'merchant',
            'store_id' => $store->id,
            'session_generation' => 1,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return [$store, User::query()->findOrFail($id)];
    }

    private function storeFixture(string $suffix): Store
    {
        $store = Store::create([
            'name' => 'Store '.$suffix,
            'slug' => 'store-'.$suffix.'-'.bin2hex(random_bytes(3)),
            'ordering_mode' => 'queue_and_order',
            'is_active' => true,
            'expires_at' => now()->addYear(),
        ]);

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

        return $store;
    }

    private function queueSession(int $storeId, string $code, string $date): int
    {
        return DB::table('queue_sessions')->insertGetId([
            'store_id' => $storeId,
            'session_code' => $code,
            'session_date' => $date,
            'status' => 'closed',
            'opened_at' => $date.' 08:00:00',
            'closed_at' => $date.' 20:00:00',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    private function queue(int $storeId, int $sessionId, int $number, string $formatted, string $name, string $status): int
    {
        return DB::table('queues')->insertGetId([
            'store_id' => $storeId,
            'queue_session_id' => $sessionId,
            'queue_number' => $number,
            'formatted_number' => $formatted,
            'customer_name' => $name,
            'source' => 'manual',
            'status' => $status,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    private function order(int $storeId, int $queueId, string $code, string $status, string $total, mixed $completedAt): void
    {
        DB::table('orders')->insert([
            'order_code' => $code,
            'store_id' => $storeId,
            'queue_id' => $queueId,
            'total_items' => 1,
            'total_price' => $total,
            'status' => $status,
            'completed_at' => $completedAt,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }
}
