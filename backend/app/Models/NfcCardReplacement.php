<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class NfcCardReplacement extends Model
{
    protected $guarded = [];

    protected function casts(): array
    {
        return ['fee' => 'decimal:2'];
    }

    public function oldCard(): BelongsTo
    {
        return $this->belongsTo(NfcCard::class, 'old_card_id');
    }

    public function replacementCard(): BelongsTo
    {
        return $this->belongsTo(NfcCard::class, 'replacement_card_id');
    }
}
