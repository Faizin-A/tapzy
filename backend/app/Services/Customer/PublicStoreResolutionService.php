<?php

namespace App\Services\Customer;

use App\Models\NfcCard;
use App\Models\Scopes\TenantScope;
use App\Models\Store;
use App\Services\NfcCard\NfcTokenGenerator;
use App\Services\Subscription\SubscriptionService;
use Illuminate\Support\Facades\Schema;

/**
 * Resolves a public NFC/QR token to an operational store for public customer
 * endpoints. Unlike NfcResolutionController (Stage 3), this service does NOT
 * update last_used_at because customer polling endpoints are called repeatedly
 * and should not pollute the card's last physical tap timestamp.
 */
class PublicStoreResolutionService
{
    public function __construct(
        private readonly NfcTokenGenerator $tokenGenerator,
        private readonly SubscriptionService $subscriptions,
    ) {}

    /**
     * Validate the token format, look up the card by its hash, verify that
     * both the card and its owning store are operationally active, and return
     * the resolved store. Returns null on any failure (caller should abort 404).
     *
     * @return array{card: NfcCard, store: Store, can_create_queue: bool, merchant_activation_available: bool}|null
     */
    public function resolve(string $token): ?array
    {
        $resolved = $this->resolveLanding($token);

        if ($resolved === null || ! $resolved['card']->isOperational() || ! $resolved['store']->isOperational()) {
            return null;
        }

        return $resolved;
    }

    /**
     * Resolve a card for the landing page, including an inactive card that is
     * still eligible for the one-time merchant activation flow.
     *
     * @return array{card: NfcCard, store: Store, can_create_queue: bool, merchant_activation_available: bool}|null
     */
    public function resolveLanding(string $token): ?array
    {
        if (! preg_match('/^[A-Za-z0-9]{40}$/', $token)) {
            return null;
        }

        $card = NfcCard::withoutGlobalScope(TenantScope::class)
            ->with('store')
            ->where('public_token_hash', $this->tokenGenerator->hash($token))
            ->first();

        if ($card === null || $card->trashed() || $card->store === null || $card->store->trashed()) {
            return null;
        }

        /** @var Store $store */
        $store = $card->store;

        $merchantActivationAvailable = false;
        $schema = Schema::connection($store->getConnectionName());
        if (! $card->is_active
            && $store->isOperational()
            && $schema->hasTable('users')
            && $schema->hasColumn('users', 'activation_status')) {
            $merchantActivationAvailable = $store->users()
                ->where('role', 'merchant')
                ->where('is_primary', true)
                ->where('activation_status', 'pending_activation')
                ->exists();
        }

        if (! $card->isOperational() && ! $merchantActivationAvailable) {
            return null;
        }

        return [
            'card' => $card,
            'store' => $store,
            'can_create_queue' => $this->subscriptions->canCreateQueue($store),
            'merchant_activation_available' => $merchantActivationAvailable,
        ];
    }
}
