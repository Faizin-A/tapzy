<?php

namespace App\Services\Platform;

use App\Models\NfcCard;
use App\Models\NfcCardInventory;
use App\Models\PlatformOrderItem;
use App\Models\PlatformProvisioningAttempt;
use App\Models\Store;
use App\Models\User;
use App\Services\Audit\AuditLogService;
use App\Services\NfcCard\NfcTokenGenerator;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class ProvisioningService
{
    public function __construct(private readonly ActivationCodeService $codes, private readonly NfcTokenGenerator $tokens, private readonly FulfillmentArtifactService $artifacts, private readonly AuditLogService $audit) {}

    /** @return array{item: PlatformOrderItem, activation_code: string|null} */
    public function provision(PlatformOrderItem $item): array
    {
        return DB::transaction(function () use ($item): array {
            $locked = PlatformOrderItem::query()->whereKey($item->id)->lockForUpdate()->firstOrFail();
            if ($locked->status === 'provisioned') {
                return ['item' => $locked->fresh(['store', 'merchant', 'card']), 'activation_code' => null];
            }
            if ($locked->order()->value('payment_status') !== 'paid') {
                throw ValidationException::withMessages(['payment' => 'Payment order belum diverifikasi.']);
            }

            $attemptNumber = ((int) $locked->attempts()->max('attempt_number')) + 1;
            $attempt = PlatformProvisioningAttempt::create([
                'platform_order_item_id' => $locked->id,
                'attempt_number' => $attemptNumber,
                'status' => 'started',
                'idempotency_key' => $locked->idempotency_key.':'.$attemptNumber,
                'source' => 'service',
            ]);
            $actor = $locked->order()->with('creator')->firstOrFail()->creator;
            $this->audit->recordPlatform('platform_order.provisioning_started', PlatformProvisioningAttempt::class, $attempt->id, $actor, [], ['item_id' => $locked->id, 'attempt' => $attemptNumber]);
            try {
                $inventory = NfcCardInventory::query()->where('status', 'available')->lockForUpdate()->first();
                if ($inventory === null) {
                    $locked->status = 'blocked_inventory';
                    $locked->failure_reason = 'No available NFC inventory.';
                    $locked->save();
                    $attempt->update(['status' => 'blocked_inventory', 'error_code' => 'inventory_exhausted']);
                    $this->audit->recordPlatform('platform_order.provisioning_blocked_inventory', PlatformProvisioningAttempt::class, $attempt->id, $actor, [], ['item_id' => $locked->id]);
                    $this->syncOrderStatus($locked->platform_order_id);

                    return ['item' => $locked->fresh(['store', 'merchant', 'card']), 'activation_code' => null];
                }

                $store = $locked->store_id ? Store::query()->lockForUpdate()->findOrFail($locked->store_id) : $this->createStore($locked);
                $merchant = $locked->merchant_user_id ? User::query()->findOrFail($locked->merchant_user_id) : $this->createMerchant($store, $locked);
                $publicToken = $this->tokens->generate();
                $card = new NfcCard([
                    'card_uid' => $inventory->uid,
                    'public_token_hash' => $this->tokens->hash($publicToken),
                    'public_token_encrypted' => Crypt::encryptString($publicToken),
                    'label' => 'Main NFC',
                    'type' => 'table',
                    'is_active' => false,
                ]);
                $card->store_id = $store->id;
                $card->inventory_id = $inventory->id;
                $card->save();
                $inventory->update(['status' => 'allocated', 'allocated_to_store_id' => $store->id, 'allocated_at' => now()]);
                $issued = $this->codes->issue($locked, 'initial');
                $locked->update(['store_id' => $store->id, 'merchant_user_id' => $merchant->id, 'nfc_card_id' => $card->id, 'status' => 'provisioned', 'provisioned_at' => now(), 'failure_reason' => null]);
                $this->artifacts->create($locked, $issued['plaintext']);
                $attempt->update(['status' => 'succeeded']);
                $this->audit->recordPlatform('platform_order.provisioning_succeeded', PlatformProvisioningAttempt::class, $attempt->id, $actor, [], ['item_id' => $locked->id, 'store_id' => $store->id, 'merchant_user_id' => $merchant->id, 'nfc_card_id' => $card->id]);
                $this->syncOrderStatus($locked->platform_order_id);

                return ['item' => $locked->fresh(['store', 'merchant', 'card']), 'activation_code' => $issued['plaintext']];
            } catch (\Throwable $e) {
                if (! $e instanceof ValidationException) {
                    $attempt->update(['status' => 'failed', 'error_code' => class_basename($e), 'error_message' => Str::limit($e->getMessage(), 500)]);
                    $locked->update(['status' => 'failed', 'failure_reason' => 'Provisioning failed.']);
                    $this->audit->recordPlatform('platform_order.provisioning_failed', PlatformProvisioningAttempt::class, $attempt->id, $actor, [], ['item_id' => $locked->id, 'error_code' => class_basename($e)]);
                }
                throw $e;
            }
        });
    }

    private function createStore(PlatformOrderItem $item): Store
    {
        $base = Str::slug('store-'.$item->id);

        $sequence = DB::table('store_code_sequences')->where('id', 1)->lockForUpdate()->firstOrFail();
        $storeCode = sprintf('TAPZY-%03d', $sequence->next_code);
        DB::table('store_code_sequences')->where('id', 1)->update(['next_code' => $sequence->next_code + 1]);

        return Store::create(['store_code' => $storeCode, 'name' => 'Store '.$item->id, 'slug' => $base.'-'.Str::lower(Str::random(6)), 'is_active' => true, 'expires_at' => null]);
    }

    private function syncOrderStatus(int $orderId): void
    {
        $items = PlatformOrderItem::query()->where('platform_order_id', $orderId)->get(['status']);
        $order = $items->first()?->order()->lockForUpdate()->first();
        if ($order === null) {
            return;
        }
        if ($items->every(fn (PlatformOrderItem $item): bool => $item->status === 'provisioned')) {
            $order->update(['status' => 'fulfillment_ready', 'provisioning_status' => 'completed']);
        } elseif ($items->contains(fn (PlatformOrderItem $item): bool => in_array($item->status, ['failed', 'blocked_inventory'], true))) {
            $order->update(['status' => 'partially_failed', 'provisioning_status' => 'partially_failed']);
        }
    }

    private function createMerchant(Store $store, PlatformOrderItem $item): User
    {
        $merchant = new User([
            'name' => 'Merchant '.$item->id,
            'username' => 'admin',
            'email' => null,
            'password' => Hash::make(Str::random(64)),
        ]);
        $merchant->role = 'merchant';
        $merchant->store_id = $store->id;
        $merchant->activation_status = 'pending_activation';
        $merchant->activation_expires_at = now()->addDays(90);
        $merchant->is_primary = true;
        $merchant->save();

        return $merchant;
    }
}
