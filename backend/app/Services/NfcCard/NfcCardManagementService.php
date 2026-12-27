<?php

namespace App\Services\NfcCard;

use App\Models\NfcCard;
use App\Models\Store;
use App\Models\User;
use App\Services\Audit\AuditLogService;
use App\Services\QrCode\QrCodeService;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Database\QueryException;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;
use RuntimeException;

class NfcCardManagementService
{
    private const CREATE_FIELDS = [
        'card_uid',
        'label',
        'type',
    ];

    private const UPDATE_FIELDS = [
        'label',
        'type',
    ];

    private const TOKEN_GENERATION_ATTEMPTS = 3;

    public function __construct(
        private readonly AuditLogService $auditLogService,
        private readonly NfcTokenGenerator $tokenGenerator,
        private readonly QrCodeService $qrCodeService,
        private readonly MerchantActivationCodeService $activationCodes,
    ) {}

    /**
     * @param  array<string, mixed>  $data
     * @return array{card: NfcCard, public_token: string, public_url: string, qr_code: array{format: string, svg: string, data_uri: string}, activation_code: string|null, activation_code_expires_at: string|null}
     */
    public function create(
        Store $store,
        array $data,
        User $actor,
        ?string $ipAddress = null,
        ?string $userAgent = null,
    ): array {
        $attributes = Arr::only($data, self::CREATE_FIELDS);

        return DB::transaction(function () use (
            $store,
            $attributes,
            $actor,
            $ipAddress,
            $userAgent,
        ): array {
            $lockedStore = Store::withTrashed()
                ->whereKey($store->getKey())
                ->lockForUpdate()
                ->firstOrFail();

            if ($lockedStore->trashed() || ! $lockedStore->is_active) {
                throw ValidationException::withMessages([
                    'store_id' => 'Store harus aktif dan belum diarsipkan untuk penerbitan kartu.',
                ]);
            }

            if (NfcCard::query()->where('store_id', $lockedStore->getKey())->exists()) {
                throw ValidationException::withMessages([
                    'store_id' => 'Store sudah memiliki kartu NFC.',
                ]);
            }

            if (NfcCard::withTrashed()->where('card_uid', $attributes['card_uid'])->exists()) {
                throw ValidationException::withMessages([
                    'card_uid' => 'UID kartu sudah digunakan.',
                ]);
            }

            for ($attempt = 1; $attempt <= self::TOKEN_GENERATION_ATTEMPTS; $attempt++) {
                $publicToken = $this->tokenGenerator->generate();

                try {
                    $card = new NfcCard([
                        'card_uid' => $attributes['card_uid'],
                        'public_token_hash' => $this->tokenGenerator->hash($publicToken),
                        'public_token_encrypted' => Crypt::encryptString($publicToken),
                        'label' => $attributes['label'],
                        'type' => $attributes['type'],
                        'is_active' => false,
                        'activated_at' => null,
                        'deactivated_at' => null,
                    ]);
                    $card->store_id = $lockedStore->getKey();
                    $card->save();

                    $this->auditLogService->recordNfcCard(
                        AuditLogService::NFC_CARD_CREATED,
                        $card,
                        $actor,
                        [],
                        $this->auditLogService->nfcCardSnapshot($card),
                        $ipAddress,
                        $userAgent,
                    );

                    $activationCode = $this->activationCodes->issueForCard($lockedStore, $card, $actor);
                    if ($activationCode !== null) {
                        $this->auditLogService->recordNfcCard(
                            'merchant.activation_code_issued',
                            $card,
                            $actor,
                            [],
                            ['expires_at' => $activationCode['expires_at']],
                            $ipAddress,
                            $userAgent,
                        );
                    }

                    $publicUrl = url('/t/'.$publicToken);
                    $qrCode = $this->qrCodeService->generateWithLabel($publicUrl, (string) $lockedStore->store_code);

                    return [
                        'card' => $card,
                        'public_token' => $publicToken,
                        'public_url' => $publicUrl,
                        'qr_code' => $qrCode,
                        'activation_code' => $activationCode['code'] ?? null,
                        'activation_code_expires_at' => $activationCode['expires_at'] ?? null,
                    ];
                } catch (QueryException $exception) {
                    if ($this->isPublicTokenCollision($exception)) {
                        continue;
                    }

                    $this->throwValidationForUniqueViolation($exception);
                }
            }

            throw new RuntimeException('Unable to generate a unique NFC token.');
        });
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function update(
        NfcCard $card,
        array $data,
        User $actor,
        ?string $ipAddress = null,
        ?string $userAgent = null,
    ): NfcCard {
        return DB::transaction(function () use ($card, $data, $actor, $ipAddress, $userAgent): NfcCard {
            $locked = NfcCard::query()->whereKey($card->getKey())->lockForUpdate()->firstOrFail();
            $oldValues = $this->auditLogService->nfcCardSnapshot($locked);

            $locked->fill(Arr::only($data, self::UPDATE_FIELDS));

            if (! $locked->isDirty()) {
                return $locked;
            }

            $locked->save();

            $this->auditLogService->recordNfcCard(
                AuditLogService::NFC_CARD_UPDATED,
                $locked,
                $actor,
                $oldValues,
                $this->auditLogService->nfcCardSnapshot($locked),
                $ipAddress,
                $userAgent,
            );

            return $locked->fresh();
        });
    }

    public function setActive(
        NfcCard $card,
        bool $active,
        User $actor,
        ?string $ipAddress = null,
        ?string $userAgent = null,
    ): NfcCard {
        return DB::transaction(function () use ($card, $active, $actor, $ipAddress, $userAgent): NfcCard {
            $locked = NfcCard::query()->whereKey($card->getKey())->lockForUpdate()->firstOrFail();

            if ($locked->is_active === $active) {
                return $locked;
            }

            if ($active) {
                $store = Store::query()->whereKey($locked->store_id)->first();

                if ($store === null || ! $store->isOperational()) {
                    throw ValidationException::withMessages([
                        'store_id' => 'Store tidak operasional.',
                    ]);
                }

                if (Schema::hasColumn('users', 'activation_status') && User::query()
                    ->where('store_id', $locked->store_id)
                    ->where('role', 'merchant')
                    ->where('is_primary', true)
                    ->where('activation_status', 'pending_activation')
                    ->exists()) {
                    throw ValidationException::withMessages([
                        'is_active' => 'Kartu harus diaktivasi oleh merchant melalui NFC terlebih dahulu.',
                    ]);
                }
            }

            $oldValues = $this->auditLogService->nfcCardSnapshot($locked);

            $locked->is_active = $active;

            if ($active) {
                $locked->activated_at = now();
                $locked->deactivated_at = null;
            } else {
                $locked->deactivated_at = now();
            }

            $locked->save();

            $this->auditLogService->recordNfcCard(
                $active
                    ? AuditLogService::NFC_CARD_ACTIVATED
                    : AuditLogService::NFC_CARD_DEACTIVATED,
                $locked,
                $actor,
                $oldValues,
                $this->auditLogService->nfcCardSnapshot($locked),
                $ipAddress,
                $userAgent,
            );

            return $locked->fresh();
        });
    }

    public function delete(
        NfcCard $card,
        User $actor,
        ?string $ipAddress = null,
        ?string $userAgent = null,
    ): void {
        DB::transaction(function () use ($card, $actor, $ipAddress, $userAgent): void {
            $locked = NfcCard::query()->whereKey($card->getKey())->lockForUpdate()->firstOrFail();
            $oldValues = $this->auditLogService->nfcCardSnapshot($locked);

            $locked->delete();

            $this->auditLogService->recordNfcCard(
                AuditLogService::NFC_CARD_DELETED,
                $locked,
                $actor,
                $oldValues,
                $this->auditLogService->nfcCardSnapshot($locked),
                $ipAddress,
                $userAgent,
            );
        });
    }

    public function publicUrl(NfcCard $card): string
    {
        if ($card->trashed() || ! is_string($card->public_token_encrypted) || $card->public_token_encrypted === '') {
            throw ValidationException::withMessages([
                'public_url' => 'URL tidak tersedia untuk kartu ini. Kartu lama perlu diterbitkan ulang.',
            ]);
        }

        try {
            $token = Crypt::decryptString($card->public_token_encrypted);
        } catch (DecryptException) {
            throw ValidationException::withMessages([
                'public_url' => 'URL kartu tidak dapat dibuka. Hubungi administrator.',
            ]);
        }

        if (! preg_match('/^[A-Za-z0-9]{40}$/', $token)) {
            throw ValidationException::withMessages([
                'public_url' => 'URL kartu tidak valid. Hubungi administrator.',
            ]);
        }

        return url('/t/'.$token);
    }

    public function getQrCode(NfcCard $card): array
    {
        $publicUrl = $this->publicUrl($card);

        return $this->qrCodeService->generateWithLabel($publicUrl, (string) $card->store?->store_code);
    }

    /** @return array{activation_code: string, expires_at: string} */
    public function reissueActivationCode(
        NfcCard $card,
        User $actor,
        ?string $ipAddress = null,
        ?string $userAgent = null,
    ): array {
        return DB::transaction(function () use ($card, $actor, $ipAddress, $userAgent): array {
            $lockedCard = NfcCard::withoutGlobalScopes()->whereKey($card->getKey())->lockForUpdate()->firstOrFail();
            $store = Store::query()->whereKey($lockedCard->store_id)->lockForUpdate()->firstOrFail();
            $issued = $this->activationCodes->reissueForCard($lockedCard, $actor);

            $this->auditLogService->recordNfcCard(
                'merchant.activation_code_reissued',
                $lockedCard,
                $actor,
                [],
                ['expires_at' => $issued['expires_at']],
                $ipAddress,
                $userAgent,
            );

            return [
                'activation_code' => $issued['code'],
                'expires_at' => $issued['expires_at'],
            ];
        });
    }

    /** @return array{activation_code: string, expires_at: string} */
    public function revealActivationCode(
        NfcCard $card,
        User $actor,
        ?string $ipAddress = null,
        ?string $userAgent = null,
    ): array {
        return DB::transaction(function () use ($card, $actor, $ipAddress, $userAgent): array {
            $lockedCard = NfcCard::withoutGlobalScopes()->whereKey($card->getKey())->lockForUpdate()->firstOrFail();
            $result = $this->activationCodes->revealForCard($lockedCard);

            $this->auditLogService->recordNfcCard(
                'activation_code_revealed',
                $lockedCard,
                $actor,
                [],
                [],
                $ipAddress,
                $userAgent,
            );

            return [
                'activation_code' => $result['code'],
                'expires_at' => $result['expires_at'],
            ];
        });
    }

    /** @return array{available: bool, requires_reissue: bool, expires_at: string|null} */
    public function activationCodeStatus(NfcCard $card): array
    {
        return $this->activationCodes->codeStatusForCard($card);
    }

    public function forceDeleteIfUnreferenced(
        NfcCard $card,
        User $actor,
        ?string $ipAddress = null,
        ?string $userAgent = null,
    ): void {
        DB::transaction(function () use ($card, $actor, $ipAddress, $userAgent): void {
            $locked = NfcCard::withTrashed()->whereKey($card->getKey())->lockForUpdate()->firstOrFail();
            $referenced = DB::table('queues')->where('nfc_card_id', $locked->getKey())->exists()
                || DB::table('orders')->where('nfc_card_id', $locked->getKey())->exists();

            if ($referenced) {
                throw ValidationException::withMessages([
                    'nfc_card' => 'Kartu memiliki histori antrean atau pesanan; gunakan arsip/nonaktifkan.',
                ]);
            }

            $this->auditLogService->recordNfcCard(
                'nfc_card.force_deleted',
                $locked,
                $actor,
                $this->auditLogService->nfcCardSnapshot($locked),
                ['permanently_deleted' => true],
                $ipAddress,
                $userAgent,
            );

            $locked->forceDelete();
        });
    }

    private function isPublicTokenCollision(QueryException $exception): bool
    {
        return str_contains(strtolower($exception->getMessage()), 'public_token_hash');
    }

    private function throwValidationForUniqueViolation(QueryException $exception): never
    {
        $message = strtolower($exception->getMessage());

        if (str_contains($message, 'card_uid') || str_contains($message, 'uq_card_uid_global')) {
            throw ValidationException::withMessages([
                'card_uid' => 'UID kartu sudah digunakan.',
            ]);
        }

        if (str_contains($message, 'active_store_id') || str_contains($message, 'uq_store_single_card')) {
            throw ValidationException::withMessages([
                'store_id' => 'Store sudah memiliki kartu NFC.',
            ]);
        }

        throw $exception;
    }
}
