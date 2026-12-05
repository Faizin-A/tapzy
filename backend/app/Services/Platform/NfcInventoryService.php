<?php

namespace App\Services\Platform;

use App\Models\NfcCardInventory;
use App\Models\User;
use App\Services\Audit\AuditLogService;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class NfcInventoryService
{
    public function __construct(private readonly AuditLogService $audit) {}

    public function import(array $rows, User $actor): int
    {
        return DB::transaction(function () use ($rows): int {
            $count = 0;
            foreach ($rows as $row) {
                $uid = trim((string) $row['uid']);
                if ($uid === '') {
                    continue;
                }
                NfcCardInventory::query()->firstOrCreate(
                    ['uid' => $uid],
                    ['raw_uid' => $row['raw_uid'] ?? $uid, 'technology' => $row['technology'] ?? null, 'card_type' => $row['card_type'] ?? null, 'status' => 'available', 'notes' => $row['notes'] ?? null],
                );
                $count++;
            }

            $this->audit->recordPlatform('nfc_inventory.imported', NfcCardInventory::class, 0, $actor, [], ['count' => $count]);

            return $count;
        });
    }

    public function allocate(): NfcCardInventory
    {
        $inventory = NfcCardInventory::query()->where('status', 'available')->lockForUpdate()->first();
        if ($inventory === null) {
            throw ValidationException::withMessages(['inventory' => 'NFC inventory tidak tersedia.']);
        }
        $inventory->update(['status' => 'allocated', 'allocated_at' => now()]);

        return $inventory;
    }
}
