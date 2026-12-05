<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;

#[Fillable(['uid', 'raw_uid', 'technology', 'card_type', 'status', 'allocated_to_store_id', 'allocated_at', 'retired_at', 'notes'])]
class NfcCardInventory extends Model
{
    protected $table = 'nfc_card_inventory';

    public function card(): HasOne
    {
        return $this->hasOne(NfcCard::class, 'inventory_id');
    }

    public function allocatedStore(): BelongsTo
    {
        return $this->belongsTo(Store::class, 'allocated_to_store_id');
    }

    protected function casts(): array
    {
        return ['allocated_at' => 'datetime', 'retired_at' => 'datetime'];
    }
}
