<?php

namespace App\Services\Notification;

use App\Models\MerchantNotification;
use App\Models\Store;
use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class StoreExpiryWarningService
{
    public const WARNING_DAYS = 30;

    public function send(Store $store, User $sender): array
    {
        $days = self::WARNING_DAYS;
        if ($store->expires_at === null || $store->expires_at->lessThanOrEqualTo(now())
            || $store->expires_at->greaterThan(now()->addDays($days))) {
            throw ValidationException::withMessages([
                'expires_at' => 'Peringatan hanya dapat dikirim dalam 30 hari sebelum tanggal kedaluwarsa.',
            ]);
        }

        $primary = User::query()->where('store_id', $store->id)->where('role', 'merchant')->where('is_primary', true)->first();
        if ($primary === null) {
            throw ValidationException::withMessages(['merchant' => 'Primary merchant aktif belum ditetapkan untuk toko ini.']);
        }

        $expires = $store->expires_at->utc()->format('Y-m-d H:i:s');
        $dedupeKey = hash('sha256', implode('|', [$store->id, $primary->id, $expires, $days]));
        $attributes = [
            'store_id' => $store->id,
            'recipient_user_id' => $primary->id,
            'sender_user_id' => $sender->id,
            'type' => 'store_expiry_warning',
            'title' => 'Masa berlaku toko segera berakhir',
            'body' => 'Perhatian! Masa berlaku toko Anda akan segera berakhir pada '.$store->expires_at->timezone(config('app.timezone'))->format('d-m-Y').'. Silakan hubungi administrator TAPZY untuk memperpanjang masa berlaku layanan.',
            'data' => ['store_name' => $store->name, 'warning_days' => $days],
            'expires_at_snapshot' => $expires,
            'warning_days' => $days,
            'dedupe_key' => $dedupeKey,
            'sent_at' => now(),
            'created_at' => now(),
            'updated_at' => now(),
        ];

        try {
            $notification = MerchantNotification::create($attributes);
            return ['notification' => $notification->load(['store', 'recipient', 'sender']), 'created' => true];
        } catch (QueryException $exception) {
            if (! str_contains(strtolower($exception->getMessage()), 'dedupe_key')
                && ! str_contains(strtolower($exception->getMessage()), 'unique')) throw $exception;
            $existing = MerchantNotification::query()->where('dedupe_key', $dedupeKey)->firstOrFail();
            return ['notification' => $existing->load(['store', 'recipient', 'sender']), 'created' => false];
        }
    }

    public function markRead(MerchantNotification $notification, User $recipient): MerchantNotification
    {
        abort_unless((int) $notification->recipient_user_id === (int) $recipient->id, 404);
        if ($notification->read_at === null) {
            $notification->read_at = now();
            $notification->save();
        }
        return $notification->fresh(['store', 'recipient']);
    }
}
