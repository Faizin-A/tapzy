<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class FulfillmentArtifact extends Model
{
    protected $guarded = [];

    protected function casts(): array
    {
        return ['created_at' => 'datetime', 'expires_at' => 'datetime', 'superseded_at' => 'datetime', 'revoked_at' => 'datetime'];
    }

    public function order(): BelongsTo
    {
        return $this->belongsTo(PlatformOrder::class, 'platform_order_id');
    }

    public function item(): BelongsTo
    {
        return $this->belongsTo(PlatformOrderItem::class, 'platform_order_item_id');
    }
}
