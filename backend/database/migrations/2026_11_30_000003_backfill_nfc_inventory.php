<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        $rows = DB::table('nfc_cards')
            ->select('card_uid', DB::raw('COUNT(*) as total'))
            ->whereNull('deleted_at')
            ->groupBy('card_uid')
            ->get();

        foreach ($rows as $row) {
            $uid = (string) $row->card_uid;
            $inventoryId = DB::table('nfc_card_inventory')->where('uid', $uid)->value('id');
            if ($inventoryId === null) {
                $inventoryId = DB::table('nfc_card_inventory')->insertGetId([
                    'uid' => $uid,
                    'raw_uid' => $uid,
                    'status' => ((int) $row->total === 1) ? 'allocated' : 'quarantined',
                    'notes' => ((int) $row->total === 1) ? 'Backfilled from legacy nfc_cards.' : 'Duplicate legacy UID requires manual reconciliation.',
                    'allocated_at' => ((int) $row->total === 1) ? now() : null,
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
            }

            if ((int) $row->total === 1) {
                DB::table('nfc_cards')->where('card_uid', $uid)->update(['inventory_id' => $inventoryId]);
                $storeId = DB::table('nfc_cards')->where('card_uid', $uid)->value('store_id');
                DB::table('nfc_card_inventory')->where('id', $inventoryId)->update(['allocated_to_store_id' => $storeId, 'updated_at' => now()]);
            }
        }
    }

    public function down(): void
    {
        DB::table('nfc_cards')->update(['inventory_id' => null]);
        DB::table('nfc_card_inventory')->where('notes', 'like', 'Backfilled from legacy%')->delete();
    }
};
