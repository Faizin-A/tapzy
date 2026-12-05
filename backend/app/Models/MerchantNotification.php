<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class MerchantNotification extends Model
{
    protected $fillable = [
        'store_id', 'recipient_user_id', 'sender_user_id', 'type', 'title', 'body', 'data',
        'expires_at_snapshot', 'warning_days', 'dedupe_key', 'sent_at', 'read_at',
    ];

    protected function casts(): array
    {
        return ['data' => 'array', 'expires_at_snapshot' => 'datetime', 'sent_at' => 'datetime', 'read_at' => 'datetime'];
    }

    public function store(): BelongsTo
    {
        return $this->belongsTo(Store::class)->withTrashed();
    }

    public function recipient(): BelongsTo
    {
        return $this->belongsTo(User::class, 'recipient_user_id')->withTrashed();
    }

    public function sender(): BelongsTo
    {
        return $this->belongsTo(User::class, 'sender_user_id')->withTrashed();
    }
}
