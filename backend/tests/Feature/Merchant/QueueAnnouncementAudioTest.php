<?php

namespace Tests\Feature\Merchant;

use App\Models\Queue;
use App\Models\Store;
use App\Models\User;
use App\Services\Merchant\QueueAnnouncementAudioService;
use App\Services\Store\StoreManagementService;
use App\Services\Subscription\SubscriptionService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Process;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class QueueAnnouncementAudioTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config([
            'services.tts.binary' => PHP_BINARY,
            'services.tts.voice' => 'id-ID-GadisNeural',
        ]);
    }

    public function test_merchant_can_fetch_cached_indonesian_tts_audio_for_own_queue(): void
    {
        Storage::fake('local');

        $processCalls = 0;
        Process::fake(function ($process) use (&$processCalls) {
            $processCalls++;
            $command = is_array($process->command) ? $process->command : [];
            $mediaFlagIndex = array_search('--write-media', $command, true);
            $this->assertNotFalse($mediaFlagIndex);
            $outputPath = $command[$mediaFlagIndex + 1];
            file_put_contents($outputPath, 'FAKE-MP3-AUDIO');

            return Process::result(output: '');
        });

        [$store, $merchant] = $this->merchantFixture('tts-own');
        $this->merchantRequest($merchant)->postJson('/api/v1/merchant/queue-session')->assertOk();

        $created = $this->merchantRequest($merchant)
            ->withHeader('Idempotency-Key', '00000000-0000-4000-8000-000000000101')
            ->postJson('/api/v1/merchant/queues/manual', ['customer_name' => 'Budi'])
            ->assertCreated();

        $queueId = (int) $created->json('data.id');

        $first = $this->merchantRequest($merchant)
            ->get("/api/v1/merchant/queues/{$queueId}/announcement-audio");

        $first->assertOk();
        $this->assertStringContainsString('audio/mpeg', (string) $first->headers->get('content-type'));
        $this->assertSame(1, $processCalls);

        Process::assertRan(function ($process) {
            $command = $process->command;

            return is_array($command)
                && $command[0] === PHP_BINARY
                && ! in_array('run', $command, true)
                && ! in_array('--with', $command, true)
                && in_array('id-ID-GadisNeural', $command, true)
                && in_array('Nomor antrean A, nol nol satu.', $command, true)
                && ! in_array('Budi', $command, true);
        });

        $second = $this->merchantRequest($merchant)
            ->get("/api/v1/merchant/queues/{$queueId}/announcement-audio");

        $second->assertOk();
        $this->assertSame(1, $processCalls);
    }

    public function test_merchant_cannot_fetch_other_store_announcement_audio_and_unauthenticated_is_rejected(): void
    {
        Storage::fake('local');
        Process::fake();

        [$storeA, $merchantA] = $this->merchantFixture('tts-a');
        [, $merchantB] = $this->merchantFixture('tts-b');

        $this->merchantRequest($merchantA)->postJson('/api/v1/merchant/queue-session')->assertOk();
        $created = $this->merchantRequest($merchantA)
            ->withHeader('Idempotency-Key', '00000000-0000-4000-8000-000000000102')
            ->postJson('/api/v1/merchant/queues/manual', ['customer_name' => 'Sari'])
            ->assertCreated();

        $queueId = (int) $created->json('data.id');

        $this->merchantRequest($merchantB)
            ->getJson("/api/v1/merchant/queues/{$queueId}/announcement-audio")
            ->assertNotFound();

        Auth::forgetGuards();
        $this->withSession([])->getJson("/api/v1/merchant/queues/{$queueId}/announcement-audio")
            ->assertUnauthorized();

        Process::assertNothingRan();
    }

    public function test_tts_failure_returns_503_and_cleans_temp_files(): void
    {
        Storage::fake('local');
        Process::fake([
            '*' => Process::result(output: '', errorOutput: 'network error', exitCode: 1),
        ]);

        [, $merchant] = $this->merchantFixture('tts-fail');
        $this->merchantRequest($merchant)->postJson('/api/v1/merchant/queue-session')->assertOk();
        $created = $this->merchantRequest($merchant)
            ->withHeader('Idempotency-Key', '00000000-0000-4000-8000-000000000103')
            ->postJson('/api/v1/merchant/queues/manual', ['customer_name' => 'Andi'])
            ->assertCreated();

        $queueId = (int) $created->json('data.id');

        $this->merchantRequest($merchant)
            ->getJson("/api/v1/merchant/queues/{$queueId}/announcement-audio")
            ->assertStatus(503)
            ->assertJsonPath('message', 'Audio pengumuman antrean sedang tidak tersedia.');

        $this->assertSame([], Storage::disk('local')->files('tts'));
    }

    public function test_missing_pinned_tts_binary_fails_closed_without_resolving_or_downloading_packages(): void
    {
        Storage::fake('local');
        config(['services.tts.binary' => '/nonexistent/tapzy-tts/edge-tts']);
        Process::fake();

        [, $merchant] = $this->merchantFixture('tts-binary-missing');
        $this->merchantRequest($merchant)->postJson('/api/v1/merchant/queue-session')->assertOk();
        $created = $this->merchantRequest($merchant)
            ->withHeader('Idempotency-Key', '00000000-0000-4000-8000-000000000105')
            ->postJson('/api/v1/merchant/queues/manual', ['customer_name' => 'Tes TTS'])
            ->assertCreated();
        $queueId = (int) $created->json('data.id');

        $this->merchantRequest($merchant)
            ->getJson("/api/v1/merchant/queues/{$queueId}/announcement-audio")
            ->assertStatus(503);

        Process::assertNothingRan();
        $this->assertSame([], Storage::disk('local')->files('tts'));
    }

    public function test_announcement_text_and_cache_identity_exclude_customer_names(): void
    {
        Storage::fake('local');
        $processCalls = 0;
        Process::fake(function ($process) use (&$processCalls) {
            $processCalls++;
            $command = is_array($process->command) ? $process->command : [];
            $outputPath = $command[array_search('--write-media', $command, true) + 1];
            file_put_contents($outputPath, 'FAKE-MP3-AUDIO');

            return Process::result(output: '');
        });

        $service = app(QueueAnnouncementAudioService::class);
        $queue = (new Queue)->forceFill([
            'formatted_number' => 'B-015',
            'customer_name' => 'Ibu Siti Rahma',
        ]);
        $anotherQueue = (new Queue)->forceFill([
            'formatted_number' => 'B-015',
            'customer_name' => 'Nama Pelanggan Berbeda',
        ]);

        $this->assertSame('Nomor antrean B, nol satu lima.', $service->buildAnnouncementText($queue));
        $this->assertSame($service->buildAnnouncementText($queue), $service->buildAnnouncementText($anotherQueue));
        $this->assertSame($service->getOrCreateAudioPath($queue), $service->getOrCreateAudioPath($anotherQueue));
        $this->assertSame(1, $processCalls);
    }

    public function test_tts_cache_pruning_removes_only_expired_cache_and_stale_temporary_files(): void
    {
        Storage::fake('local');
        $disk = Storage::disk('local');
        $expiredCache = 'tts/'.str_repeat('a', 64).'.mp3';
        $freshCache = 'tts/'.str_repeat('b', 64).'.mp3';
        $oldTemporary = 'tts/tmp-123e4567-e89b-12d3-a456-426614174000.mp3';
        $unrecognized = 'tts/customer-name.mp3';

        foreach ([$expiredCache, $freshCache, $oldTemporary, $unrecognized] as $path) {
            $disk->put($path, 'audio');
        }
        touch($disk->path($expiredCache), now()->subDays(31)->timestamp);
        touch($disk->path($oldTemporary), now()->subDays(2)->timestamp);

        Artisan::call('tts:prune-cache');

        $this->assertFalse($disk->exists($expiredCache));
        $this->assertFalse($disk->exists($oldTemporary));
        $this->assertTrue($disk->exists($freshCache));
        $this->assertTrue($disk->exists($unrecognized));
    }

    public function test_tts_cache_pruner_skips_while_audio_response_holds_a_shared_lock(): void
    {
        Storage::fake('local');
        $disk = Storage::disk('local');
        $expiredCache = 'tts/'.str_repeat('c', 64).'.mp3';
        $disk->put($expiredCache, 'audio');
        touch($disk->path($expiredCache), now()->subDays(31)->timestamp);

        $activeResponse = fopen($disk->path('tts-retention.lock'), 'c');
        $this->assertNotFalse($activeResponse);
        $this->assertTrue(flock($activeResponse, LOCK_SH));

        Artisan::call('tts:prune-cache');
        $this->assertTrue($disk->exists($expiredCache));

        flock($activeResponse, LOCK_UN);
        fclose($activeResponse);
        Artisan::call('tts:prune-cache');
        $this->assertFalse($disk->exists($expiredCache));
    }

    /** @return array{0: Store, 1: User} */
    private function merchantFixture(string $suffix): array
    {
        $admin = User::factory()->superAdmin()->create();
        $store = app(StoreManagementService::class)->create([
            'name' => 'Store '.$suffix,
            'expires_at' => now()->addYear(),
        ], $admin);
        $merchant = $store->users()->where('is_primary', true)->firstOrFail();
        $merchant->forceFill(['activation_status' => 'active', 'activated_at' => now()])->save();
        $merchant->refresh();
        app(SubscriptionService::class)->startTrial($store, $merchant);

        return [$store, $merchant];
    }

    private function merchantRequest(User $merchant): static
    {
        Auth::forgetGuards();
        $this->flushSession();

        return $this->withHeaders([
            'Origin' => 'http://localhost:3000',
            'Referer' => 'http://localhost:3000/',
        ])->withSession(['auth_session_generation' => (int) $merchant->session_generation])
            ->actingAs($merchant, 'web');
    }
}
