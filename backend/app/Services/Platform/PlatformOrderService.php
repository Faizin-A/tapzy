<?php

namespace App\Services\Platform;

use App\Jobs\ProvisionPlatformOrderItem;
use App\Models\PlatformOrder;
use App\Models\PlatformOrderEffectivePayment;
use App\Models\PlatformOrderItem;
use App\Models\PlatformOrderPayment;
use App\Models\User;
use App\Services\Audit\AuditLogService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class PlatformOrderService
{
    public function __construct(private readonly AuditLogService $audit) {}

    public function create(array $data, User $actor): PlatformOrder
    {
        return DB::transaction(function () use ($data, $actor): PlatformOrder {
            $order = PlatformOrder::create([
                'order_number' => 'PO-'.now()->format('YmdHis').'-'.Str::upper(Str::random(5)),
                'status' => 'payment_pending',
                'payment_status' => 'unpaid',
                'provisioning_status' => 'pending',
                'created_by_user_id' => $actor->id,
                ...collect($data)->only(['recipient_name', 'recipient_phone', 'recipient_email', 'shipping_address'])->all(),
            ]);
            foreach ($data['items'] as $index => $item) {
                $quantity = max(1, (int) ($item['quantity'] ?? 1));
                for ($unit = 1; $unit <= $quantity; $unit++) {
                    PlatformOrderItem::create([
                        'platform_order_id' => $order->id,
                        'description' => $item['description'] ?? null,
                        'idempotency_key' => $order->id.':'.($index + 1).':'.$unit,
                    ]);
                }
            }

            $this->audit->recordPlatform('platform_order.created', PlatformOrder::class, $order->id, $actor, [], ['order_number' => $order->order_number, 'item_count' => $order->items()->count()]);

            return $order->load('items');
        });
    }

    public function recordPayment(PlatformOrder $order, array $data, User $actor, ?string $ip = null, ?string $agent = null): PlatformOrderPayment
    {
        if ($order->status === 'cancelled') {
            throw ValidationException::withMessages(['order' => 'Order sudah dibatalkan.']);
        }

        $payment = $order->payments()->create(collect($data)->only(['amount', 'currency', 'method', 'reference'])->all());
        $this->audit->recordPlatform('platform_order.payment_created', PlatformOrderPayment::class, $payment->id, $actor, [], ['platform_order_id' => $order->id, 'amount' => (string) $payment->amount, 'currency' => $payment->currency, 'method' => $payment->method], $ip, $agent);

        return $payment;
    }

    public function verifyPayment(PlatformOrderPayment $payment, User $actor, ?string $ip = null, ?string $agent = null): PlatformOrderPayment
    {
        return DB::transaction(function () use ($payment, $actor, $ip, $agent): PlatformOrderPayment {
            $locked = PlatformOrderPayment::query()->whereKey($payment->id)->lockForUpdate()->firstOrFail();
            $order = PlatformOrder::query()->whereKey($locked->platform_order_id)->lockForUpdate()->firstOrFail();
            $effective = PlatformOrderEffectivePayment::query()->whereKey($order->id)->lockForUpdate()->first();
            if ($locked->status === 'verified') {
                if ($effective !== null && $effective->payment_id !== $locked->id) {
                    throw ValidationException::withMessages(['payment' => 'Order sudah memiliki pembayaran efektif yang berbeda.']);
                }

                if ($effective === null) {
                    $effective = PlatformOrderEffectivePayment::create([
                        'platform_order_id' => $order->id,
                        'payment_id' => $locked->id,
                        'set_by_user_id' => $actor->id,
                    ]);
                }

                if ($order->provisioning_status === 'pending') {
                    $this->dispatchProvisioning($order);
                }

                return $locked;
            }
            if (! in_array($locked->status, ['pending', 'submitted'], true)) {
                throw ValidationException::withMessages(['payment' => 'Payment tidak dapat diverifikasi.']);
            }
            if ($effective !== null && $effective->payment_id !== $locked->id) {
                throw ValidationException::withMessages(['payment' => 'Order sudah memiliki pembayaran efektif.']);
            }
            $locked->update(['status' => 'verified', 'verified_by_user_id' => $actor->id, 'verified_at' => now()]);
            if ($effective === null) {
                PlatformOrderEffectivePayment::create([
                    'platform_order_id' => $order->id,
                    'payment_id' => $locked->id,
                    'set_by_user_id' => $actor->id,
                ]);
            }
            $order->update(['payment_status' => 'paid', 'status' => 'provisioning', 'provisioning_status' => 'in_progress']);
            $this->audit->recordPlatform('platform_order.payment_verified', PlatformOrderPayment::class, $locked->id, $actor, [], ['platform_order_id' => $order->id, 'status' => 'verified'], $ip, $agent);
            $this->dispatchProvisioning($order);

            return $locked->fresh();
        });
    }

    public function rejectPayment(PlatformOrderPayment $payment, string $reason, User $actor, ?string $ip = null, ?string $agent = null): PlatformOrderPayment
    {
        DB::transaction(function () use ($payment, $reason, $actor, $ip, $agent): void {
            $locked = PlatformOrderPayment::query()->whereKey($payment->id)->lockForUpdate()->firstOrFail();
            if ($locked->status === 'verified' || PlatformOrderEffectivePayment::query()->where('payment_id', $locked->id)->exists()) {
                throw ValidationException::withMessages(['payment' => 'Payment efektif tidak dapat ditolak.']);
            }
            if (! in_array($locked->status, ['pending', 'submitted'], true)) {
                throw ValidationException::withMessages(['payment' => 'Payment tidak dapat ditolak.']);
            }
            $locked->update(['status' => 'rejected', 'rejection_reason' => $reason]);
            $this->audit->recordPlatform('platform_order.payment_rejected', PlatformOrderPayment::class, $locked->id, $actor, [], ['reason' => $reason], $ip, $agent);
        });

        return $payment->fresh();
    }

    private function dispatchProvisioning(PlatformOrder $order): void
    {
        $order->items()->whereIn('status', ['pending', 'failed', 'blocked_inventory'])->get()->each(
            fn (PlatformOrderItem $item) => ProvisionPlatformOrderItem::dispatch($item->id)->afterCommit(),
        );
    }
}
