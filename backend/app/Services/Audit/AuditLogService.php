<?php

namespace App\Services\Audit;

use App\Models\AuditLog;
use App\Models\NfcCard;
use App\Models\Product;
use App\Models\Queue;
use App\Models\QueueSession;
use App\Models\Store;
use App\Models\StoreSubscription;
use App\Models\User;

class AuditLogService
{
    public const STORE_CREATED = 'store.created';

    public const STORE_UPDATED = 'store.updated';

    public const STORE_ACTIVATED = 'store.activated';

    public const STORE_DEACTIVATED = 'store.deactivated';

    public const STORE_EXPIRY_UPDATED = 'store.expiry_updated';

    public const STORE_DELETED = 'store.deleted';

    public const MERCHANT_CREATED = 'merchant.created';

    public const MERCHANT_UPDATED = 'merchant.updated';

    public const MERCHANT_DEACTIVATED = 'merchant.deactivated';

    public const MERCHANT_ACTIVATED = 'merchant.activated';

    public const MERCHANT_PASSWORD_RESET = 'merchant.password_reset';

    public const MERCHANT_RECOVERY_TOKEN_ISSUED = 'merchant.recovery_token_issued';

    public const MERCHANT_RECOVERY_TOKEN_REISSUED = 'merchant.recovery_token_reissued';

    public const MERCHANT_RECOVERY_TOKEN_REVOKED = 'merchant.recovery_token_revoked';

    public const MERCHANT_RECOVERY_FAILED = 'merchant.recovery_failed';

    public const NFC_CARD_CREATED = 'nfc_card.created';

    public const NFC_CARD_UPDATED = 'nfc_card.updated';

    public const NFC_CARD_ACTIVATED = 'nfc_card.activated';

    public const NFC_CARD_DEACTIVATED = 'nfc_card.deactivated';

    public const NFC_CARD_DELETED = 'nfc_card.deleted';

    public const PRODUCT_CREATED = 'product.created';

    public const PRODUCT_UPDATED = 'product.updated';

    public const PRODUCT_DELETED = 'product.deleted';

    public const PRODUCT_STATUS_UPDATED = 'product.status_updated';

    public const QUEUE_SESSION_OPENED = 'queue_session.opened';

    public const QUEUE_SESSION_CLOSED = 'queue_session.closed';

    public const QUEUE_SESSION_RESET = 'queue_session.reset';

    private const REDACTED = '[REDACTED]';

    private const SENSITIVE_KEYS = [
        'password',
        'password_confirmation',
        'token',
        'access_token',
        'refresh_token',
        'remember_token',
        'api_key',
        'secret',
        'authorization',
        'card_token',
        'card_token_hash',
        'nfc_token',
        'nfc_token_hash',
        'public_token',
        'public_token_hash',
        'nfc_public_token',
        'nfc_public_token_hash',
        'digest',
        'token_digest',
        'password_hash',
        'pepper',
        'encryption_key',
        'encryption_secret',
    ];

    /**
     * Build a whitelisted, UTC-normalised snapshot of a store.
     *
     * @return array<string, mixed>
     */
    public function storeSnapshot(Store $store): array
    {
        return [
            'name' => $store->name,
            'slug' => $store->slug,
            'description' => $store->description,
            'phone' => $store->phone,
            'address' => $store->address,
            'google_maps_url' => $store->google_maps_url,
            'avg_service_time' => $store->avg_service_time,
            'queue_prefix' => $store->queue_prefix,
            'ordering_mode' => $store->ordering_mode,
            'is_active' => $store->is_active,
            'expires_at' => $store->expires_at?->utc()->toIso8601String(),
        ];
    }

    /**
     * Build a whitelisted, UTC-normalised snapshot of an NFC card.
     *
     * @return array<string, mixed>
     */
    public function nfcCardSnapshot(NfcCard $card): array
    {
        return [
            'store_id' => $card->store_id,
            'card_uid' => $card->card_uid,
            'label' => $card->label,
            'type' => $card->type,
            'is_active' => $card->is_active,
            'last_used_at' => $card->last_used_at?->utc()->toIso8601String(),
            'activated_at' => $card->activated_at?->utc()->toIso8601String(),
            'deactivated_at' => $card->deactivated_at?->utc()->toIso8601String(),
            'deleted_at' => $card->deleted_at?->utc()->toIso8601String(),
        ];
    }

    /**
     * Append a store audit log entry.
     *
     * @param  array<string, mixed>  $oldValues
     * @param  array<string, mixed>  $newValues
     */
    public function record(
        string $action,
        Store $store,
        User $actor,
        array $oldValues = [],
        array $newValues = [],
        ?string $ipAddress = null,
        ?string $userAgent = null,
    ): AuditLog {
        return $this->recordEntity(
            $action,
            (int) $store->getKey(),
            Store::class,
            (int) $store->getKey(),
            $actor,
            $oldValues,
            $newValues,
            $ipAddress,
            $userAgent,
        );
    }

    /**
     * Append an NFC card audit log entry.
     *
     * @param  array<string, mixed>  $oldValues
     * @param  array<string, mixed>  $newValues
     */
    public function recordNfcCard(
        string $action,
        NfcCard $card,
        User $actor,
        array $oldValues = [],
        array $newValues = [],
        ?string $ipAddress = null,
        ?string $userAgent = null,
    ): AuditLog {
        return $this->recordEntity(
            $action,
            (int) $card->store_id,
            NfcCard::class,
            (int) $card->getKey(),
            $actor,
            $oldValues,
            $newValues,
            $ipAddress,
            $userAgent,
        );
    }

    /** @param array<string, mixed> $oldValues @param array<string, mixed> $newValues */
    public function recordMerchant(
        string $action,
        User $merchant,
        User $actor,
        array $oldValues = [],
        array $newValues = [],
        ?string $ipAddress = null,
        ?string $userAgent = null,
    ): AuditLog {
        return $this->recordEntity(
            $action,
            (int) $merchant->store_id,
            User::class,
            (int) $merchant->getKey(),
            $actor,
            $oldValues,
            $newValues,
            $ipAddress,
            $userAgent,
        );
    }

    /** @param array<string, mixed> $oldValues @param array<string, mixed> $newValues */
    public function recordSystem(
        string $action,
        Store $store,
        array $oldValues = [],
        array $newValues = [],
        ?int $entityId = null,
    ): AuditLog {
        $log = new AuditLog;
        $log->store_id = (int) $store->getKey();
        $log->user_id = null;
        $log->action = $action;
        $log->entity_type = StoreSubscription::class;
        $log->entity_id = $entityId ?? (int) $store->getKey();
        $log->old_values = $oldValues === [] ? null : $this->sanitize($oldValues);
        $log->new_values = $newValues === [] ? null : $this->sanitize($newValues);
        $log->save();

        return $log;
    }

    public function recordPlatform(
        string $action,
        string $entityType,
        int $entityId,
        User $actor,
        array $oldValues = [],
        array $newValues = [],
        ?string $ipAddress = null,
        ?string $userAgent = null,
    ): AuditLog {
        $log = new AuditLog;
        $log->store_id = null;
        $log->user_id = $actor->getKey();
        $log->action = $action;
        $log->entity_type = $entityType;
        $log->entity_id = $entityId;
        $log->old_values = $oldValues === [] ? null : $this->sanitize($oldValues);
        $log->new_values = $newValues === [] ? null : $this->sanitize($newValues);
        $log->ip_address = $ipAddress;
        $log->user_agent = $userAgent;
        $log->save();

        return $log;
    }

    /** @return array<string, mixed> */
    public function merchantSnapshot(User $merchant): array
    {
        return [
            'name' => $merchant->name,
            'username' => $merchant->username,
            'email' => $merchant->email,
            'role' => $merchant->role,
            'store_id' => $merchant->store_id,
            'is_primary' => $merchant->is_primary,
            'deleted_at' => $merchant->deleted_at?->utc()->toIso8601String(),
        ];
    }

    /**
     * Append a product audit log entry.
     *
     * @param  array<string, mixed>  $oldValues
     * @param  array<string, mixed>  $newValues
     */
    public function recordProduct(
        string $action,
        Product $product,
        User $actor,
        array $oldValues = [],
        array $newValues = [],
        ?string $ipAddress = null,
        ?string $userAgent = null,
    ): AuditLog {
        return $this->recordEntity(
            $action,
            (int) $product->store_id,
            Product::class,
            (int) $product->getKey(),
            $actor,
            $oldValues,
            $newValues,
            $ipAddress,
            $userAgent,
        );
    }

    /**
     * Append an audit entry for a manual order payment-status update.
     *
     * @param  array<string, mixed>  $oldValues
     * @param  array<string, mixed>  $newValues
     */
    public function recordOrderPaymentStatus(
        int $storeId,
        int $queueId,
        User $actor,
        array $oldValues,
        array $newValues,
        ?string $ipAddress = null,
        ?string $userAgent = null,
    ): AuditLog {
        return $this->recordEntity(
            'order.payment_status_updated',
            $storeId,
            Queue::class,
            $queueId,
            $actor,
            $oldValues,
            $newValues,
            $ipAddress,
            $userAgent,
        );
    }

    /** @return array<string, mixed> */
    public function productSnapshot(Product $product): array
    {
        return [
            'name' => $product->name,
            'description' => $product->description,
            'price' => (string) $product->price,
            'category' => $product->category,
            'image_url' => $product->image_url,
            'is_available' => $product->is_available,
            'is_active' => $product->is_active,
            'deleted_at' => $product->deleted_at?->utc()->toIso8601String(),
        ];
    }

    /** @return array<string, mixed> */
    public function queueSessionSnapshot(QueueSession $session): array
    {
        return [
            'session_code' => $session->session_code,
            'session_date' => $session->session_date?->toDateString(),
            'last_queue_number' => $session->last_queue_number,
            'status' => $session->status,
            'opened_at' => $session->opened_at?->utc()->toIso8601String(),
            'closed_at' => $session->closed_at?->utc()->toIso8601String(),
        ];
    }

    /** @param array<string, mixed> $oldValues @param array<string, mixed> $newValues */
    public function recordQueueSession(
        string $action,
        QueueSession $session,
        User $actor,
        array $oldValues = [],
        array $newValues = [],
        ?string $ipAddress = null,
        ?string $userAgent = null,
    ): AuditLog {
        return $this->recordEntity(
            $action,
            (int) $session->store_id,
            QueueSession::class,
            (int) $session->getKey(),
            $actor,
            $oldValues,
            $newValues,
            $ipAddress,
            $userAgent,
        );
    }

    /**
     * @param  array<string, mixed>  $oldValues
     * @param  array<string, mixed>  $newValues
     */
    private function recordEntity(
        string $action,
        int $storeId,
        string $entityType,
        int $entityId,
        User $actor,
        array $oldValues = [],
        array $newValues = [],
        ?string $ipAddress = null,
        ?string $userAgent = null,
    ): AuditLog {
        $log = new AuditLog;
        $log->store_id = $storeId;
        $log->user_id = $actor->getKey();
        $log->action = $action;
        $log->entity_type = $entityType;
        $log->entity_id = $entityId;
        $log->old_values = $oldValues === [] ? null : $this->sanitize($oldValues);
        $log->new_values = $newValues === [] ? null : $this->sanitize($newValues);
        $log->ip_address = $ipAddress;
        $log->user_agent = $userAgent;
        $log->save();

        return $log;
    }

    public function redactSensitiveText(?string $value): ?string
    {
        if ($value === null || $value === '') {
            return $value;
        }

        foreach ([
            '/\b[A-Za-z0-9]{64}\b/' => self::REDACTED,
            '/\bBearer\s+[A-Za-z0-9._~+\/=-]+/i' => 'Bearer '.self::REDACTED,
            '/\b(authorization)\b(\s*[:=]\s*)((?:Basic|Bearer)\s+)?\S+/i' => '$1$2$3'.self::REDACTED,
            '/\b(password|passwd|pass|token|secret|pepper|api[_-]?key)\b(\s*[:=]\s*)(\S+)/i' => '$1$2'.self::REDACTED,
        ] as $pattern => $replacement) {
            $redacted = preg_replace($pattern, $replacement, $value);
            if ($redacted === null) {
                return self::REDACTED;
            }
            $value = $redacted;
        }

        return $value;
    }

    /**
     * Recursively redact sensitive keys before persisting an audit payload.
     *
     * @param  array<mixed>  $values
     * @return array<mixed>
     */
    private function sanitize(array $values): array
    {
        foreach ($values as $key => $value) {
            if (is_string($key) && in_array(strtolower($key), self::SENSITIVE_KEYS, true)) {
                $values[$key] = self::REDACTED;

                continue;
            }

            if (is_array($value)) {
                $values[$key] = $this->sanitize($value);
            }
        }

        return $values;
    }
}
