<?php

namespace Tests\Feature\Admin;

use App\Models\MerchantRecoveryRequest;
use App\Models\Store;
use App\Models\User;
use App\Services\Audit\AuditLogService;
use App\Services\Platform\MerchantRecoveryService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request as HttpRequest;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\RateLimiter;
use Tests\TestCase;

class MerchantRecoveryTokenTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config([
            'services.tapzy.recovery_pepper' => 'test-only-recovery-pepper',
            'services.tapzy.recovery_token_ttl_minutes' => 15,
        ]);
    }

    public function test_super_admin_can_issue_a_single_token_without_merchant_login(): void
    {
        $admin = User::factory()->superAdmin()->create();
        $merchant = $this->merchant($this->store('issued'));

        $response = $this->adminRequest($admin)
            ->postJson("/api/v1/admin/merchants/{$merchant->id}/recovery-token");

        $response->assertCreated()
            ->assertHeader('Pragma', 'no-cache')
            ->assertHeader('Cache-Control', 'no-store, private')
            ->assertJsonPath('success', true)
            ->assertJsonPath('token_type', 'merchant_recovery')
            ->assertJsonPath('recovery.status', 'approved')
            ->assertJsonMissingPath('recovery.token_digest');

        $token = $response->json('token');
        $recovery = MerchantRecoveryRequest::query()->findOrFail($response->json('recovery.id'));
        $digest = app(MerchantRecoveryService::class)->digest($token);

        self::assertSame(64, strlen($token));
        self::assertSame($digest, $recovery->token_digest);
        self::assertTrue($recovery->expires_at->between(now()->addMinutes(14), now()->addMinutes(16)));
        self::assertSame(1, MerchantRecoveryRequest::query()->where('status', 'approved')->count());

        $audit = DB::table('audit_logs')
            ->where('action', AuditLogService::MERCHANT_RECOVERY_TOKEN_ISSUED)
            ->latest('id')
            ->first();
        self::assertNotNull($audit);
        $this->assertStringNotContainsString($token, (string) $audit->new_values);
        $this->assertStringNotContainsString($digest, (string) $audit->new_values);
    }

    public function test_index_and_show_never_return_token_or_digest(): void
    {
        $admin = User::factory()->superAdmin()->create();
        $merchant = $this->merchant($this->store('index-show'));
        $issued = $this->issue($admin, $merchant);
        $token = $issued['token'];
        $digest = $issued['recovery']->token_digest;

        $index = $this->adminRequest($admin)->getJson('/api/v1/admin/merchant-recovery-requests');
        $show = $this->adminRequest($admin)->getJson("/api/v1/admin/merchant-recovery-requests/{$issued['recovery']->id}");

        $index->assertOk();
        $show->assertOk();
        $this->assertStringNotContainsString($token, $index->getContent());
        $this->assertStringNotContainsString($digest, $index->getContent());
        $this->assertStringNotContainsString($token, $show->getContent());
        $this->assertStringNotContainsString($digest, $show->getContent());
    }

    public function test_recovery_audit_redacts_sensitive_free_text_without_losing_metadata(): void
    {
        $admin = User::factory()->superAdmin()->create();
        $merchant = $this->merchant($this->store('audit-redaction'));
        $service = app(MerchantRecoveryService::class);
        $tokenLike = str_repeat('Q', 64);
        $digest = $service->digest(str_repeat('R', 64));
        $normalText = 'Identitas diverifikasi via WhatsApp.';

        $this->adminRequest($admin)
            ->postJson("/api/v1/admin/merchants/{$merchant->id}/recovery-token", [
                'delivery_method' => 'whatsapp',
                'note' => $normalText.' '.$tokenLike.' '.$digest.' token=super-secret-value',
            ])
            ->assertCreated();

        $values = $this->latestAuditValues(AuditLogService::MERCHANT_RECOVERY_TOKEN_ISSUED);

        self::assertSame('whatsapp', $values['delivery_method']);
        self::assertSame($merchant->id, $values['target_user_id']);
        self::assertSame($merchant->store_id, $values['store_id']);
        self::assertArrayHasKey('expires_at', $values);
        self::assertStringContainsString($normalText, $values['note']);
        self::assertStringContainsString('[REDACTED]', $values['note']);
        self::assertStringNotContainsString($tokenLike, $values['note']);
        self::assertStringNotContainsString($digest, $values['note']);
        self::assertStringNotContainsString('super-secret-value', $values['note']);
    }

    public function test_redact_sensitive_text_removes_authorization_credentials_and_keeps_metadata(): void
    {
        $service = app(AuditLogService::class);

        $cases = [
            'authorization: Basic dXNlcjpwYXNz' => 'authorization: Basic [REDACTED]',
            'Authorization: Basic dXNlcjpwYXNz' => 'Authorization: Basic [REDACTED]',
            'Authorization: Bearer abcdef123456' => 'Authorization: Bearer [REDACTED]',
            'AUTHORIZATION :  bAsIc   ZXhhbXBsZQ==' => 'AUTHORIZATION :  bAsIc   [REDACTED]',
            'authorization=Basic dXNlcjpwYXNz' => 'authorization=Basic [REDACTED]',
            'Bearer abcdef123456' => 'Bearer [REDACTED]',
            'authorization:' => 'authorization:',
            'X-Request-ID: abc-123' => 'X-Request-ID: abc-123',
            'token=super-secret api_key=another-secret password=secret-value secret=secret-value pepper=secret-value' => 'token=[REDACTED] api_key=[REDACTED] password=[REDACTED] secret=[REDACTED] pepper=[REDACTED]',
            'Identitas diverifikasi via WhatsApp.' => 'Identitas diverifikasi via WhatsApp.',
        ];

        foreach ($cases as $input => $expected) {
            self::assertSame($expected, $service->redactSensitiveText($input));
        }

        $redacted = $service->redactSensitiveText('authorization: Basic dXNlcjpwYXNz');
        self::assertIsString($redacted);
        self::assertStringNotContainsString('dXNlcjpwYXNz', $redacted);
    }

    public function test_recovery_rejection_reason_is_redacted_before_persistence_and_response(): void
    {
        $admin = User::factory()->superAdmin()->create();
        $merchant = $this->merchant($this->store('audit-reason'));
        $service = app(MerchantRecoveryService::class);
        $normalReason = 'Dokumen identitas tidak cocok.';

        $normal = $this->recoveryRequest($merchant);
        $normalResponse = $this->adminRequest($admin)
            ->postJson("/api/v1/admin/merchant-recovery-requests/{$normal->id}/reject", [
                'reason' => $normalReason,
            ])
            ->assertOk();

        $normalValues = $this->latestAuditValues('merchant.recovery_rejected');
        self::assertSame($normalReason, $normalValues['reason']);
        self::assertSame($normalReason, $normal->fresh()->rejection_reason);
        $normalResponse->assertJsonPath('data.rejection_reason', $normalReason);

        $tokenLike = str_repeat('S', 64);
        $digest = $service->digest(str_repeat('T', 64));
        $basicCredential = 'dXNlcjpwYXNz';
        $bearerCredential = 'bearer-secret';
        $sensitive = $this->recoveryRequest($merchant);
        $sensitiveResponse = $this->adminRequest($admin)
            ->postJson("/api/v1/admin/merchant-recovery-requests/{$sensitive->id}/reject", [
                'reason' => $tokenLike.' '.$digest.' authorization: Basic '.$basicCredential
                    .' Authorization: Bearer '.$bearerCredential
                    .' api_key=api-key-secret secret=super-secret-value',
            ])
            ->assertOk();

        $sensitiveValues = $this->latestAuditValues('merchant.recovery_rejected');
        $storedReason = $sensitive->fresh()->rejection_reason;

        self::assertSame($sensitiveValues['reason'], $storedReason);
        $sensitiveResponse->assertJsonPath('data.rejection_reason', $storedReason);

        foreach ([$tokenLike, $digest, $basicCredential, $bearerCredential, 'api-key-secret', 'super-secret-value'] as $secret) {
            self::assertStringNotContainsString($secret, $sensitiveValues['reason']);
            self::assertStringNotContainsString($secret, $storedReason);
            self::assertStringNotContainsString($secret, $sensitiveResponse->getContent());
        }
    }

    public function test_reissue_and_revoke_audits_redact_sensitive_free_text(): void
    {
        $admin = User::factory()->superAdmin()->create();
        $merchant = $this->merchant($this->store('audit-token-events'));
        $issued = $this->issue($admin, $merchant);
        $token = $issued['token'];
        $digest = $issued['recovery']->token_digest;

        $reissued = $this->adminRequest($admin)
            ->postJson("/api/v1/admin/merchant-recovery-requests/{$issued['recovery']->id}/reissue", [
                'note' => $token.' '.$digest.' token=super-secret-value',
            ])
            ->assertOk();

        $reissuedValues = $this->latestAuditValues(AuditLogService::MERCHANT_RECOVERY_TOKEN_REISSUED);
        self::assertStringNotContainsString($token, $reissuedValues['note']);
        self::assertStringNotContainsString($digest, $reissuedValues['note']);
        self::assertStringNotContainsString('super-secret-value', $reissuedValues['note']);

        $currentToken = $reissued->json('token');
        $currentDigest = MerchantRecoveryRequest::query()
            ->findOrFail($reissued->json('recovery.id'))
            ->token_digest;

        $this->adminRequest($admin)
            ->postJson("/api/v1/admin/merchant-recovery-requests/{$issued['recovery']->id}/revoke", [
                'note' => $currentToken.' '.$currentDigest.' pepper=super-secret-value',
            ])
            ->assertNoContent();

        $revokedValues = $this->latestAuditValues(AuditLogService::MERCHANT_RECOVERY_TOKEN_REVOKED);
        self::assertStringNotContainsString($currentToken, $revokedValues['reason']);
        self::assertStringNotContainsString($currentDigest, $revokedValues['reason']);
        self::assertStringNotContainsString('super-secret-value', $revokedValues['reason']);
    }

    public function test_merchant_can_complete_recovery_without_being_logged_in(): void
    {
        $admin = User::factory()->superAdmin()->create();
        $merchant = $this->merchant($this->store('complete-public'));
        config(['session.driver' => 'database']);
        $issued = $this->issue($admin, $merchant);
        $oldGeneration = $merchant->session_generation;
        DB::table(config('session.table'))->insert([
            'id' => 'recovery-session-before',
            'user_id' => $merchant->id,
            'ip_address' => '192.0.2.50',
            'user_agent' => 'recovery-test',
            'payload' => base64_encode('{}'),
            'last_activity' => time(),
        ]);

        $this->postJson('/api/v1/merchant/recovery/complete', [
            'token' => $issued['token'],
            'password' => 'New-Recovery-Pass-123',
            'password_confirmation' => 'New-Recovery-Pass-123',
        ])->assertOk()->assertJsonPath('success', true);

        self::assertGreaterThan($oldGeneration, $merchant->fresh()->session_generation);
        $this->assertDatabaseMissing('sessions', ['id' => 'recovery-session-before']);
        self::assertTrue(password_verify('New-Recovery-Pass-123', $merchant->fresh()->password));
        self::assertSame('used', $issued['recovery']->fresh()->status);
    }

    public function test_reissue_invalidates_the_old_token(): void
    {
        $admin = User::factory()->superAdmin()->create();
        $merchant = $this->merchant($this->store('reissue'));
        $issued = $this->issue($admin, $merchant);

        $reissued = $this->adminRequest($admin)
            ->postJson("/api/v1/admin/merchant-recovery-requests/{$issued['recovery']->id}/reissue")
            ->assertOk()
            ->assertHeader('Cache-Control', 'no-store, private');

        $newToken = $reissued->json('token');
        self::assertNotSame($issued['token'], $newToken);
        $this->complete($issued['token'])->assertUnprocessable()->assertJsonValidationErrors('token');
        $this->complete($newToken)->assertOk();
    }

    public function test_new_issuance_invalidates_the_previous_active_token(): void
    {
        $admin = User::factory()->superAdmin()->create();
        $merchant = $this->merchant($this->store('new-issue'));
        $first = $this->issue($admin, $merchant);
        $second = $this->issue($admin, $merchant);

        self::assertSame(1, MerchantRecoveryRequest::query()->where('status', 'approved')->count());
        self::assertSame(1, MerchantRecoveryRequest::query()->where('status', 'expired')->count());

        $this->complete($first['token'])->assertUnprocessable()->assertJsonValidationErrors('token');
        $this->complete($second['token'])->assertOk();

        self::assertSame(0, MerchantRecoveryRequest::query()->where('status', 'approved')->count());
        self::assertSame(1, MerchantRecoveryRequest::query()->where('status', 'used')->count());
        self::assertSame(1, MerchantRecoveryRequest::query()->where('status', 'expired')->count());
    }

    public function test_revoke_invalidates_the_active_token_without_changing_password(): void
    {
        $admin = User::factory()->superAdmin()->create();
        $merchant = $this->merchant($this->store('revoke'));
        $issued = $this->issue($admin, $merchant);
        $oldPassword = $merchant->password;

        $this->adminRequest($admin)
            ->postJson("/api/v1/admin/merchant-recovery-requests/{$issued['recovery']->id}/revoke")
            ->assertNoContent();

        $this->complete($issued['token'])->assertUnprocessable()->assertJsonValidationErrors('token');
        self::assertSame($oldPassword, $merchant->fresh()->password);
        self::assertSame('expired', $issued['recovery']->fresh()->status);
    }

    public function test_merchant_request_remains_a_signal_and_admin_can_issue_for_it(): void
    {
        $admin = User::factory()->superAdmin()->create();
        $store = $this->store('request-signal');
        $merchant = $this->merchant($store);

        $request = $this->merchantRequest($merchant)
            ->postJson('/api/v1/merchant/recovery-requests')
            ->assertAccepted()
            ->assertJsonPath('request.status', 'pending')
            ->assertJsonMissingPath('token');

        $recoveryId = (int) $request->json('request.id');
        self::assertSame('pending', MerchantRecoveryRequest::query()->findOrFail($recoveryId)->status);

        $issued = $this->adminRequest($admin)
            ->postJson("/api/v1/admin/merchant-recovery-requests/{$recoveryId}/issue")
            ->assertCreated();

        $this->complete($issued->json('token'))->assertOk();
    }

    public function test_guest_and_merchant_cannot_issue_recovery_tokens(): void
    {
        $merchant = $this->merchant($this->store('forbidden'));

        $this->postJson("/api/v1/admin/merchants/{$merchant->id}/recovery-token")
            ->assertUnauthorized();

        $this->merchantRequest($merchant)
            ->postJson("/api/v1/admin/merchants/{$merchant->id}/recovery-token")
            ->assertForbidden();
    }

    public function test_soft_deleted_merchant_and_non_merchant_targets_are_rejected(): void
    {
        $admin = User::factory()->superAdmin()->create();
        $merchant = $this->merchant($this->store('deleted-target'));
        $merchant->delete();

        $this->adminRequest($admin)
            ->postJson("/api/v1/admin/merchants/{$merchant->id}/recovery-token")
            ->assertUnprocessable()
            ->assertJsonValidationErrors('merchant');

        $this->adminRequest($admin)
            ->postJson("/api/v1/admin/merchants/{$admin->id}/recovery-token")
            ->assertUnprocessable()
            ->assertJsonValidationErrors('merchant');
    }

    public function test_recovery_is_allowed_for_expired_and_inactive_stores_without_mutating_them(): void
    {
        $admin = User::factory()->superAdmin()->create();
        $expiredStore = $this->store('expired', ['expires_at' => now()->subDay()]);
        $inactiveStore = $this->store('inactive', ['is_active' => false]);
        $expiredMerchant = $this->merchant($expiredStore);
        $inactiveMerchant = $this->merchant($inactiveStore);

        foreach ([[$expiredStore, $expiredMerchant], [$inactiveStore, $inactiveMerchant]] as [$store, $merchant]) {
            $storeBefore = DB::table('stores')->where('id', $store->id)->first();
            $subscriptionsBefore = DB::table('store_subscriptions')->where('store_id', $store->id)->count();

            $issued = $this->issue($admin, $merchant);
            $this->complete($issued['token'])->assertOk();

            $storeAfter = DB::table('stores')->where('id', $store->id)->first();
            self::assertSame($storeBefore->is_active, $storeAfter->is_active);
            self::assertSame($storeBefore->expires_at, $storeAfter->expires_at);
            self::assertSame(
                $subscriptionsBefore,
                DB::table('store_subscriptions')->where('store_id', $store->id)->count(),
            );
        }
    }

    public function test_approve_alias_issues_a_token_for_a_pending_request(): void
    {
        $admin = User::factory()->superAdmin()->create();
        $merchant = $this->merchant($this->store('approve-alias'));
        $pending = app(MerchantRecoveryService::class)->createRequest($merchant);

        $issued = $this->adminRequest($admin)
            ->postJson("/api/v1/admin/merchant-recovery-requests/{$pending->id}/approve")
            ->assertCreated();

        $this->complete($issued->json('token'))->assertOk();
    }

    public function test_soft_deleted_store_target_is_rejected(): void
    {
        $admin = User::factory()->superAdmin()->create();
        $store = $this->store('deleted-store');
        $merchant = $this->merchant($store);
        $store->delete();

        $this->adminRequest($admin)
            ->postJson("/api/v1/admin/merchants/{$merchant->id}/recovery-token")
            ->assertUnprocessable()
            ->assertJsonValidationErrors('merchant');
    }

    public function test_token_ttl_is_configurable(): void
    {
        config(['services.tapzy.recovery_token_ttl_minutes' => 2]);
        $admin = User::factory()->superAdmin()->create();
        $merchant = $this->merchant($this->store('ttl'));

        $response = $this->adminRequest($admin)
            ->postJson("/api/v1/admin/merchants/{$merchant->id}/recovery-token")
            ->assertCreated();

        $recovery = MerchantRecoveryRequest::query()->findOrFail($response->json('recovery.id'));
        self::assertTrue($recovery->expires_at->between(now()->addMinute(), now()->addMinutes(3)));
        self::assertLessThanOrEqual(120, $response->json('expires_in_seconds'));
    }

    public function test_empty_pepper_fails_closed_before_issuing_a_token(): void
    {
        config(['services.tapzy.recovery_pepper' => '']);
        $admin = User::factory()->superAdmin()->create();
        $merchant = $this->merchant($this->store('no-pepper'));

        try {
            app(MerchantRecoveryService::class)->issueForMerchant($merchant->id, $admin);
            self::fail('Recovery issuance must fail when the pepper is empty.');
        } catch (\RuntimeException $exception) {
            self::assertStringContainsString('TAPZY_RECOVERY_PEPPER', $exception->getMessage());
        }

        self::assertSame(0, MerchantRecoveryRequest::query()->count());
    }

    public function test_completion_rate_limit_is_enforced_per_token_across_ips(): void
    {
        $token = str_repeat('E', 64);

        for ($attempt = 1; $attempt <= 5; $attempt++) {
            $this->withServerVariables(['REMOTE_ADDR' => '192.0.2.10'])
                ->postJson('/api/v1/merchant/recovery/complete', [
                    'token' => $token,
                    'password' => 'New-Recovery-Pass-123',
                    'password_confirmation' => 'New-Recovery-Pass-123',
                ])
                ->assertUnprocessable();
        }

        $this->withServerVariables(['REMOTE_ADDR' => '192.0.2.11'])
            ->postJson('/api/v1/merchant/recovery/complete', [
                'token' => $token,
                'password' => 'New-Recovery-Pass-123',
                'password_confirmation' => 'New-Recovery-Pass-123',
            ])
            ->assertStatus(429);
    }

    public function test_completion_rate_limit_is_enforced_per_ip_across_tokens(): void
    {
        for ($attempt = 1; $attempt <= 5; $attempt++) {
            $this->withServerVariables(['REMOTE_ADDR' => '192.0.2.20'])
                ->postJson('/api/v1/merchant/recovery/complete', [
                    'token' => str_repeat((string) $attempt, 64),
                    'password' => 'New-Recovery-Pass-123',
                    'password_confirmation' => 'New-Recovery-Pass-123',
                ])
                ->assertUnprocessable();
        }

        $this->withServerVariables(['REMOTE_ADDR' => '192.0.2.20'])
            ->postJson('/api/v1/merchant/recovery/complete', [
                'token' => str_repeat('M', 64),
                'password' => 'New-Recovery-Pass-123',
                'password_confirmation' => 'New-Recovery-Pass-123',
            ])
            ->assertStatus(429);
    }

    public function test_issuance_rate_limit_is_enforced_per_admin_and_target(): void
    {
        $admin = User::factory()->superAdmin()->create();
        $merchant = $this->merchant($this->store('issue-limit'));

        for ($attempt = 1; $attempt <= 6; $attempt++) {
            $response = $this->adminRequest($admin)
                ->postJson("/api/v1/admin/merchants/{$merchant->id}/recovery-token");

            if ($attempt < 6) {
                $response->assertCreated();
            } else {
                $response->assertStatus(429);
            }
        }
    }

    public function test_issue_rate_limit_uses_merchant_target_across_recovery_requests(): void
    {
        $admin = User::factory()->superAdmin()->create();
        $merchant = $this->merchant($this->store('issue-target'));
        $first = $this->recoveryRequest($merchant);
        $second = $this->recoveryRequest($merchant);

        for ($attempt = 1; $attempt <= 5; $attempt++) {
            $response = $this->adminRequest($admin)
                ->postJson("/api/v1/admin/merchant-recovery-requests/{$first->id}/issue");

            $attempt === 1 ? $response->assertCreated() : $response->assertUnprocessable();
        }

        $this->adminRequest($admin)
            ->postJson("/api/v1/admin/merchant-recovery-requests/{$second->id}/issue")
            ->assertStatus(429);
    }

    public function test_issue_rate_limit_uses_separate_buckets_for_different_merchants(): void
    {
        $admin = User::factory()->superAdmin()->create();
        $merchantA = $this->merchant($this->store('issue-target-a'));
        $merchantB = $this->merchant($this->store('issue-target-b'));
        $first = $this->recoveryRequest($merchantA);
        $second = $this->recoveryRequest($merchantB);

        for ($attempt = 1; $attempt <= 5; $attempt++) {
            $response = $this->adminRequest($admin)
                ->postJson("/api/v1/admin/merchant-recovery-requests/{$first->id}/issue");

            $attempt === 1 ? $response->assertCreated() : $response->assertUnprocessable();
        }

        $this->adminRequest($admin)
            ->postJson("/api/v1/admin/merchant-recovery-requests/{$second->id}/issue")
            ->assertCreated();
    }

    public function test_reissue_rate_limit_uses_merchant_target_across_recovery_requests(): void
    {
        $admin = User::factory()->superAdmin()->create();
        $merchant = $this->merchant($this->store('reissue-target'));
        $first = $this->issue($admin, $merchant)['recovery'];
        $second = $this->recoveryRequest($merchant);

        for ($attempt = 1; $attempt <= 5; $attempt++) {
            $this->adminRequest($admin)
                ->postJson("/api/v1/admin/merchant-recovery-requests/{$first->id}/reissue")
                ->assertOk();
        }

        $this->adminRequest($admin)
            ->postJson("/api/v1/admin/merchant-recovery-requests/{$second->id}/reissue")
            ->assertStatus(429);
    }

    public function test_revoke_rate_limit_is_enforced(): void
    {
        $admin = User::factory()->superAdmin()->create();
        $merchant = $this->merchant($this->store('revoke-limit'));
        $recovery = $this->recoveryRequest($merchant, 'approved');

        for ($attempt = 1; $attempt <= 21; $attempt++) {
            $response = $this->adminRequest($admin)
                ->postJson("/api/v1/admin/merchant-recovery-requests/{$recovery->id}/revoke");

            if ($attempt === 1) {
                $response->assertNoContent();
            } elseif ($attempt < 21) {
                $response->assertUnprocessable();
            } else {
                $response->assertStatus(429);
            }
        }
    }

    public function test_unresolved_recovery_target_does_not_bypass_target_limiter(): void
    {
        $admin = User::factory()->superAdmin()->create();

        for ($attempt = 1; $attempt <= 6; $attempt++) {
            $response = $this->adminRequest($admin)
                ->postJson('/api/v1/admin/merchant-recovery-requests/999999/issue');

            if ($attempt < 6) {
                $response->assertNotFound();
            } else {
                $response->assertStatus(429);
            }
        }
    }

    public function test_merchant_recovery_limiter_keys_do_not_contain_plaintext_token(): void
    {
        $admin = User::factory()->superAdmin()->create();
        $merchant = $this->merchant($this->store('limiter-key'));
        $token = str_repeat('Q', 64);
        $recovery = $this->recoveryRequest($merchant, token: $token);

        $request = HttpRequest::create(
            "/api/v1/admin/merchant-recovery-requests/{$recovery->id}/issue",
            'POST',
        );
        $request->setUserResolver(fn () => $admin);
        $request->setRouteResolver(fn () => new class($recovery->id)
        {
            public function __construct(private readonly int $id) {}

            public function parameter($key, $default = null)
            {
                return $key === 'recovery' ? $this->id : $default;
            }
        });

        $limits = RateLimiter::limiter('merchant-recovery-issue')($request);
        self::assertIsArray($limits);

        $keys = array_map(static fn ($limit): string => (string) $limit->key, $limits);
        self::assertContains('merchant-recovery-issue-target:'.$merchant->id, $keys);

        foreach ($keys as $key) {
            self::assertStringNotContainsString($token, $key);
            self::assertStringNotContainsString($recovery->token_digest, $key);
        }
    }

    public function test_used_recovery_cannot_be_reissued(): void
    {
        $admin = User::factory()->superAdmin()->create();
        $merchant = $this->merchant($this->store('used-reissue'));
        $issued = $this->issue($admin, $merchant);
        $this->complete($issued['token'])->assertOk();

        $this->adminRequest($admin)
            ->postJson("/api/v1/admin/merchant-recovery-requests/{$issued['recovery']->id}/reissue")
            ->assertUnprocessable()
            ->assertJsonValidationErrors('recovery');
    }

    public function test_expired_pending_and_rejected_tokens_use_the_same_generic_response(): void
    {
        $merchant = $this->merchant($this->store('generic-statuses'));
        $service = app(MerchantRecoveryService::class);
        $tokens = [
            'expired' => str_repeat('F', 64),
            'pending' => str_repeat('G', 64),
            'rejected' => str_repeat('H', 64),
            'used' => str_repeat('I', 64),
        ];

        foreach ($tokens as $status => $token) {
            MerchantRecoveryRequest::query()->create([
                'user_id' => $merchant->id,
                'token_digest' => $service->digest($token),
                'status' => $status,
                'issued_at' => now(),
                'expires_at' => $status === 'expired' ? now()->subMinute() : now()->addMinutes(15),
                'used_at' => $status === 'used' ? now() : null,
            ]);
        }

        $responses = [];
        foreach ($tokens as $token) {
            $responses[] = $this->complete($token)->assertUnprocessable()->getContent();
        }
        $responses[] = $this->complete(str_repeat('J', 64))->assertUnprocessable()->getContent();

        self::assertCount(1, array_unique($responses));

        $audits = DB::table('audit_logs')
            ->where('action', AuditLogService::MERCHANT_RECOVERY_FAILED)
            ->get();
        self::assertCount(5, $audits);
        foreach ($audits as $audit) {
            $this->assertStringNotContainsString('F', (string) $audit->new_values);
            $this->assertStringNotContainsString('G', (string) $audit->new_values);
            $this->assertStringNotContainsString('H', (string) $audit->new_values);
            $this->assertStringNotContainsString('I', (string) $audit->new_values);
        }
    }

    private function recoveryRequest(User $merchant, string $status = 'pending', ?string $token = null): MerchantRecoveryRequest
    {
        $token ??= strtoupper(bin2hex(random_bytes(32)));

        return MerchantRecoveryRequest::query()->create([
            'user_id' => $merchant->id,
            'token_digest' => app(MerchantRecoveryService::class)->digest($token),
            'status' => $status,
            'issued_at' => now(),
            'expires_at' => now()->addMinutes(15),
            'used_at' => $status === 'used' ? now() : null,
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    private function latestAuditValues(string $action): array
    {
        $audit = DB::table('audit_logs')->where('action', $action)->latest('id')->first();
        self::assertNotNull($audit);

        return json_decode((string) $audit->new_values, true, 512, JSON_THROW_ON_ERROR);
    }

    /**
     * @return array{token: string, recovery: MerchantRecoveryRequest}
     */
    private function issue(User $admin, User $merchant): array
    {
        $response = $this->adminRequest($admin)
            ->postJson("/api/v1/admin/merchants/{$merchant->id}/recovery-token")
            ->assertCreated();

        return [
            'token' => $response->json('token'),
            'recovery' => MerchantRecoveryRequest::query()->findOrFail($response->json('recovery.id')),
        ];
    }

    private function complete(string $token)
    {
        return $this->postJson('/api/v1/merchant/recovery/complete', [
            'token' => $token,
            'password' => 'New-Recovery-Pass-123',
            'password_confirmation' => 'New-Recovery-Pass-123',
        ]);
    }

    private function store(string $suffix, array $attributes = []): Store
    {
        return Store::query()->create([
            'name' => 'Recovery store '.$suffix,
            'slug' => 'recovery-'.$suffix,
            'is_active' => true,
            'expires_at' => now()->addYear(),
            ...$attributes,
        ]);
    }

    private function merchant(Store $store): User
    {
        return User::factory()->merchant($store)->create()->refresh();
    }

    private function adminRequest(User $admin): static
    {
        Auth::forgetGuards();
        app('session')->forgetDrivers();

        return $this->withSpaOrigin()
            ->withSession(['auth_session_generation' => 1])
            ->actingAs($admin, 'web');
    }

    private function merchantRequest(User $merchant): static
    {
        Auth::forgetGuards();
        app('session')->forgetDrivers();

        return $this->withSpaOrigin()
            ->withSession(['auth_session_generation' => 1])
            ->actingAs($merchant, 'web');
    }

    private function withSpaOrigin(): static
    {
        return $this->withHeaders(['Origin' => 'http://localhost:3000', 'Referer' => 'http://localhost:3000/']);
    }
}
