<?php

namespace Tests\Feature\Merchant;

use App\Models\MerchantRecoveryRequest;
use App\Models\User;
use App\Services\Platform\MerchantRecoveryService;
use App\Services\Store\StoreManagementService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class MerchantPasswordRecoveryTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config([
            'services.tapzy.recovery_pepper' => 'test-only-recovery-pepper',
            'session.driver' => 'database',
        ]);
    }

    public function test_password_recovery_rejects_passwords_shorter_than_twelve_characters(): void
    {
        $this->postJson('/api/v1/merchant/recovery/complete', [
            'token' => str_repeat('A', 64),
            'password' => 'elevenchars',
            'password_confirmation' => 'elevenchars',
        ])->assertUnprocessable()->assertJsonValidationErrors('password')->assertJsonMissingPath('errors.token');
    }

    public function test_password_recovery_rejects_a_twelve_character_password_without_mixed_case_and_number(): void
    {
        $this->postJson('/api/v1/merchant/recovery/complete', [
            'token' => str_repeat('A', 64),
            'password' => 'abcdefghijkl',
            'password_confirmation' => 'abcdefghijkl',
        ])->assertUnprocessable()->assertJsonValidationErrors('password')->assertJsonMissingPath('errors.token');
    }

    public function test_malformed_and_unknown_recovery_tokens_have_the_same_generic_response(): void
    {
        $message = 'Token recovery tidak valid atau sudah kedaluwarsa.';
        $malformed = $this->completeRecovery('not-a-valid-token');
        $unknown = $this->completeRecovery(str_repeat('Z', 64));

        $malformed->assertUnprocessable()->assertJsonPath('message', $message);
        $unknown->assertUnprocessable()->assertJsonPath('message', $message);
        self::assertSame($unknown->getContent(), $malformed->getContent());
    }

    public function test_valid_password_recovery_is_one_time_and_revokes_existing_database_sessions(): void
    {
        $merchant = $this->merchantFixture();
        $service = app(MerchantRecoveryService::class);
        $token = str_repeat('B', 64);
        $recovery = MerchantRecoveryRequest::create([
            'user_id' => $merchant->id,
            'token_digest' => $service->digest($token),
            'status' => 'approved',
            'issued_at' => now(),
            'expires_at' => now()->addHours(24),
        ]);
        $oldGeneration = $merchant->session_generation;
        DB::table(config('session.table'))->insert([
            'id' => 'session-before-recovery',
            'user_id' => $merchant->id,
            'ip_address' => '192.0.2.40',
            'user_agent' => 'recovery-test',
            'payload' => base64_encode('{}'),
            'last_activity' => time(),
        ]);

        $this->postJson('/api/v1/merchant/recovery/complete', [
            'token' => $token,
            'password' => 'New-Recovery-Pass-123',
            'password_confirmation' => 'New-Recovery-Pass-123',
        ])->assertOk();

        $this->assertGreaterThan($oldGeneration, $merchant->fresh()->session_generation);
        $this->assertDatabaseMissing('sessions', ['id' => 'session-before-recovery']);
        $this->assertSame('used', $recovery->fresh()->status);
        $this->assertTrue(password_verify('New-Recovery-Pass-123', $merchant->fresh()->password));

        $this->postJson('/api/v1/merchant/recovery/complete', [
            'token' => $token,
            'password' => 'Another-Recovery-Pass-456',
            'password_confirmation' => 'Another-Recovery-Pass-456',
        ])->assertUnprocessable()->assertJsonValidationErrors('token');
    }

    public function test_expired_and_unknown_recovery_tokens_have_the_same_generic_response(): void
    {
        $merchant = $this->merchantFixture();
        $service = app(MerchantRecoveryService::class);
        $expiredToken = str_repeat('C', 64);
        MerchantRecoveryRequest::create([
            'user_id' => $merchant->id,
            'token_digest' => $service->digest($expiredToken),
            'status' => 'approved',
            'issued_at' => now()->subDays(2),
            'expires_at' => now()->subDay(),
        ]);

        $expired = $this->completeRecovery($expiredToken);
        $unknown = $this->completeRecovery(str_repeat('D', 64));

        $expired->assertUnprocessable();
        $unknown->assertUnprocessable();
        $this->assertSame($expired->getContent(), $unknown->getContent());
    }

    private function completeRecovery(string $token)
    {
        return $this->postJson('/api/v1/merchant/recovery/complete', [
            'token' => $token,
            'password' => 'New-Recovery-Pass-123',
            'password_confirmation' => 'New-Recovery-Pass-123',
        ]);
    }

    private function merchantFixture(): User
    {
        $admin = User::factory()->superAdmin()->create();
        $store = app(StoreManagementService::class)->create([
            'name' => 'Recovery test store',
            'expires_at' => now()->addYear(),
        ], $admin);
        $merchant = $store->users()->where('role', 'merchant')->firstOrFail();
        $merchant->forceFill(['activation_status' => 'active', 'activated_at' => now()])->save();

        return $merchant->fresh();
    }
}
