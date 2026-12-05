<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ActivationCode extends Model
{
    protected $guarded = [];

    protected $hidden = ['digest'];

    protected function casts(): array
    {
        return ['issued_at' => 'datetime', 'expires_at' => 'datetime', 'used_at' => 'datetime', 'revoked_at' => 'datetime'];
    }

    public function item(): BelongsTo
    {
        return $this->belongsTo(PlatformOrderItem::class, 'platform_order_item_id');
    }
}
