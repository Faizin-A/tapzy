<?php

namespace App\Services\Platform;

use App\Models\NfcCard;
use App\Models\NfcCardInventory;
use App\Models\NfcCardReplacement;
use App\Models\User;
use App\Services\Audit\AuditLogService;
use App\Services\NfcCard\NfcTokenGenerator;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class NfcReplacementService
{
    public function __construct(private readonly NfcTokenGenerator $tokens, private readonly AuditLogService $audit) {}

    public function replace(NfcCard $oldCard, User $actor, string $reason): NfcCardReplacement
    {
        return DB::transaction(function () use ($oldCard, $actor, $reason): NfcCardReplacement {
            $old = NfcCard::query()->whereKey($oldCard->id)->lockForUpdate()->firstOrFail();
            $inventory = NfcCardInventory::query()->where('status', 'available')->lockForUpdate()->first();
            if ($inventory === null) {
                throw ValidationException::withMessages(['inventory' => 'NFC inventory tidak tersedia.']);
            }
            $publicToken = $this->tokens->generate();
            $replacement = NfcCard::create(['store_id' => $old->store_id, 'inventory_id' => $inventory->id, 'card_uid' => $inventory->uid, 'public_token_hash' => $this->tokens->hash($publicToken), 'public_token_encrypted' => Crypt::encryptString($publicToken), 'label' => $old->label.' replacement', 'type' => $old->type, 'is_active' => false]);
            $old->update(['is_active' => false, 'deactivated_at' => now()]);
            $inventory->update(['status' => 'allocated', 'allocated_to_store_id' => $old->store_id, 'allocated_at' => now()]);

            $result = NfcCardReplacement::create(['old_card_id' => $old->id, 'replacement_card_id' => $replacement->id, 'reason' => $reason, 'created_by_user_id' => $actor->id]);
            $this->audit->recordPlatform('nfc_card.replaced', NfcCardReplacement::class, $result->id, $actor, [], ['old_card_id' => $old->id, 'replacement_card_id' => $replacement->id, 'store_id' => $old->store_id]);

            return $result;
        });
    }
}
