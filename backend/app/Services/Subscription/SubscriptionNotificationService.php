<?php

namespace App\Services\Subscription;

use App\Models\MerchantNotification;
use App\Models\Store;
use App\Models\User;

class SubscriptionNotificationService
{
    public function notifyPrimary(Store $store, string $type, string $title, string $body, array $data = []): ?MerchantNotification
    {
        $primary = User::query()
            ->where('store_id', $store->id)
            ->where('role', 'merchant')
            ->where('is_primary', true)
            ->whereNull('deleted_at')
            ->first();

        if ($primary === null) {
            return null;
        }

        $dedupeKey = hash('sha256', implode('|', [$store->id, $type, $data['dedupe_suffix'] ?? '']));

        return MerchantNotification::query()->firstOrCreate(
            ['dedupe_key' => $dedupeKey],
            [
                'store_id' => $store->id,
                'recipient_user_id' => $primary->id,
                'sender_user_id' => null,
                'type' => $type,
                'title' => $title,
                'body' => $body,
                'data' => $data,
                'sent_at' => now(),
            ]
        );
    }
}
