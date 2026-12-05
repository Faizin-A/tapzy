<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PlatformOrderItemCurrentCode extends Model
{
    protected $table = 'platform_order_item_current_codes';

    protected $primaryKey = 'platform_order_item_id';

    public $incrementing = false;

    protected $guarded = [];

    public function item(): BelongsTo
    {
        return $this->belongsTo(PlatformOrderItem::class, 'platform_order_item_id');
    }

    public function code(): BelongsTo
    {
        return $this->belongsTo(ActivationCode::class, 'activation_code_id');
    }
}
