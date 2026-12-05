<?php

namespace App\Services\Platform;

use App\Models\ActivationCode;
use App\Models\PlatformOrderItem;
use App\Models\PlatformOrderItemCurrentCode;
use App\Services\Audit\AuditLogService;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class ActivationCodeService
{
    public const TTL_DAYS = 90;

    public function __construct(private readonly AuditLogService $audit) {}

    /** @return array{model: ActivationCode, plaintext: string} */
    public function issue(PlatformOrderItem $item, ?string $reason = null): array
    {
        $plaintext = $this->generate();
        $digest = $this->digest($plaintext);

        $code = DB::transaction(function () use ($item, $digest, $reason): ActivationCode {
            $locked = PlatformOrderItem::query()->whereKey($item->id)->lockForUpdate()->firstOrFail();
            $current = PlatformOrderItemCurrentCode::query()->whereKey($locked->id)->lockForUpdate()->first();
            if ($current !== null) {
                $old = ActivationCode::query()->whereKey($current->activation_code_id)->lockForUpdate()->first();
                if ($old !== null && $old->status === 'active') {
                    $old->status = 'superseded';
                    $old->revoked_at = now();
                    $old->reason = $reason ?? 'reissued';
                    $old->save();
                }
            }
            $code = ActivationCode::create([
                'platform_order_item_id' => $locked->id,
                'digest' => $digest,
                'status' => 'active',
                'issued_at' => now(),
                'expires_at' => now()->addDays(self::TTL_DAYS),
                'reason' => $reason,
            ]);
            PlatformOrderItemCurrentCode::updateOrCreate(
                ['platform_order_item_id' => $locked->id],
                ['activation_code_id' => $code->id],
            );
            $actor = $locked->order()->with('creator')->firstOrFail()->creator;
            $this->audit->recordPlatform('merchant.activation_code_issued', ActivationCode::class, $code->id, $actor, [], ['item_id' => $locked->id, 'expires_at' => $code->expires_at->utc()->toIso8601String(), 'reason' => $reason]);

            return $code;
        });

        return ['model' => $code, 'plaintext' => $plaintext];
    }

    public function findValid(string $plaintext): ActivationCode
    {
        $code = ActivationCode::query()->where('digest', $this->digest($plaintext))->first();
        if ($code === null || $code->status !== 'active' || $code->expires_at->isPast()) {
            throw ValidationException::withMessages(['code' => 'Kode aktivasi tidak valid atau sudah kedaluwarsa.']);
        }

        return $code;
    }

    public function consume(ActivationCode $code): void
    {
        $code->status = 'used';
        $code->used_at = now();
        $code->save();
        $actor = $code->item()->with('order.creator')->firstOrFail()->order->creator;
        $this->audit->recordPlatform('merchant.activation_code_used', ActivationCode::class, $code->id, $actor, [], ['item_id' => $code->platform_order_item_id]);
    }

    public function digest(string $plaintext): string
    {
        $pepper = (string) config('services.tapzy.activation_pepper');
        if ($pepper === '') {
            throw new \RuntimeException('TAPZY_ACTIVATION_PEPPER belum dikonfigurasi.');
        }

        return hash_hmac('sha256', $plaintext, $pepper);
    }

    private function generate(): string
    {
        $alphabet = 'ABCDEFGHJKLMNPQRSTUVWXYZ23456789';
        $bytes = random_bytes(20);
        $code = '';
        for ($i = 0; $i < 20; $i++) {
            $code .= $alphabet[ord($bytes[$i]) % strlen($alphabet)];
        }

        return $code;
    }
}
