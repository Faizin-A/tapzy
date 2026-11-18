<?php

namespace Tests\Feature;

use App\Models\NfcCard;
use App\Models\Store;
use App\Models\User;
use App\Services\NfcCard\NfcCardManagementService;
use App\Services\NfcCard\NfcTokenGenerator;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Auth;
use Tests\TestCase;

class NfcEncryptedUrlTest extends TestCase
{
    use RefreshDatabase;

    public function test_new_nfc_url_can_be_retrieved_repeatedly_only_by_super_admin(): void
    {
        $store = Store::query()->create(['name' => 'NFC Test', 'slug' => 'nfc-test', 'is_active' => true, 'expires_at' => now()->addYear()]);
        $admin = User::factory()->superAdmin()->create();
        $result = app(NfcCardManagementService::class)->create($store, [
            'card_uid' => 'LOCAL-TEST-UID', 'label' => 'Test card', 'type' => 'table',
        ], $admin);
        $card = $result['card']->fresh();
        $token = $result['public_token'];

        self::assertSame(hash('sha256', $token), $card->public_token_hash);
        self::assertNotSame($token, $card->public_token_encrypted);
        self::assertSame($token, Crypt::decryptString($card->public_token_encrypted));
        $expectedUrl = url('/t/'.$token);
        self::assertSame($expectedUrl, app(NfcCardManagementService::class)->publicUrl($card));
        self::assertSame($expectedUrl, app(NfcCardManagementService::class)->publicUrl($card));
        self::assertArrayNotHasKey('public_token_encrypted', $card->toArray());
        self::assertArrayNotHasKey('public_token_hash', $card->toArray());

        $this->superAdminRequest($admin)->getJson("/api/v1/admin/nfc-cards/{$card->id}/url")
            ->assertOk()->assertJsonPath('data.public_url', $expectedUrl);
        $merchant = User::factory()->merchant($store)->create();
        $this->merchantRequest($merchant)->getJson("/api/v1/admin/nfc-cards/{$card->id}/url")->assertForbidden();
    }

    public function test_old_hash_only_card_has_no_retrievable_url(): void
    {
        $store = Store::query()->create(['name' => 'Legacy NFC Test', 'slug' => 'legacy-nfc-test', 'is_active' => true, 'expires_at' => now()->addYear()]);
        $card = new NfcCard;
        $card->forceFill([
            'store_id' => $store->id, 'card_uid' => 'LEGACY-UID', 'public_token_hash' => hash('sha256', 'not-a-token'),
            'label' => 'Legacy', 'type' => 'table', 'is_active' => true,
        ])->save();

        $this->expectException(\Illuminate\Validation\ValidationException::class);
        app(NfcCardManagementService::class)->publicUrl($card);
    }

    private function superAdminRequest(User $admin): static
    {
        Auth::forgetGuards();
        app('session')->forgetDrivers();
        return $this->withHeaders(['Origin' => 'http://localhost:3000', 'Referer' => 'http://localhost:3000/'])
            ->withSession(['auth_session_generation' => 1])->actingAs($admin, 'web');
    }

    private function merchantRequest(User $merchant): static
    {
        Auth::forgetGuards();
        app('session')->forgetDrivers();
        return $this->withHeaders(['Origin' => 'http://localhost:3000', 'Referer' => 'http://localhost:3000/'])
            ->withSession(['auth_session_generation' => 1])->actingAs($merchant, 'web');
    }
}
