<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PlatformOrderEffectivePayment extends Model
{
    protected $table = 'platform_order_effective_payments';

    protected $primaryKey = 'platform_order_id';

    public $incrementing = false;

    protected $keyType = 'int';

    protected $guarded = [];

    public function order(): BelongsTo
    {
        return $this->belongsTo(PlatformOrder::class, 'platform_order_id');
    }

    public function payment(): BelongsTo
    {
        return $this->belongsTo(PlatformOrderPayment::class, 'payment_id');
    }
}
