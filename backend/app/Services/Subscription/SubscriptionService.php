<?php

namespace App\Services\Subscription;

use App\Models\Store;
use App\Models\StoreSubscription;
use App\Models\Scopes\TenantScope;
use App\Models\SubscriptionPayment;
use App\Models\SubscriptionPlan;
use App\Models\User;
use App\Services\Audit\AuditLogService;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class SubscriptionService
{
    public function __construct(private readonly AuditLogService $audit, private readonly ?SubscriptionNotificationService $notifications = null) {}

    public function currentSubscription(Store $store): ?StoreSubscription
    {
        if (! \Illuminate\Support\Facades\Schema::hasTable('store_subscriptions')) {
            return null;
        }

        return StoreSubscription::withoutGlobalScope(TenantScope::class)
            ->where('store_id', $store->id)
            ->where('is_current', true)
            ->with('plan')
            ->first();
    }

    public function startTrial(Store $store, ?User $actor = null, ?string $ip = null, ?string $agent = null): StoreSubscription
    {
        return DB::transaction(function () use ($store, $actor, $ip, $agent): StoreSubscription {
            $lockedStore = Store::query()->whereKey($store->id)->lockForUpdate()->firstOrFail();
            $existing = StoreSubscription::withoutGlobalScope(TenantScope::class)->where('store_id', $lockedStore->id)->where('is_current', true)->lockForUpdate()->first();

            if ($existing !== null) {
                return $existing;
            }

            if ($lockedStore->trial_used_at !== null) {
                throw ValidationException::withMessages(['trial' => 'Trial sudah pernah digunakan untuk toko ini.']);
            }

            $subscription = new StoreSubscription;
            $subscription->store_id = $lockedStore->id;
            $subscription->plan_id = null;
            $subscription->status = 'trialing';
            $subscription->is_current = true;
            $subscription->trial_ends_at = now()->addDays(7);
            $subscription->current_period_start = now();
            $subscription->current_period_end = now()->addDays(7);
            $subscription->save();

            $lockedStore->expires_at = $subscription->trial_ends_at;
            $lockedStore->trial_used_at = now();
            $lockedStore->save();

            if ($actor !== null) {
                $this->audit->record('subscription.trial_started', $lockedStore, $actor, [], [
                    'subscription_id' => $subscription->id,
                    'trial_ends_at' => $subscription->trial_ends_at?->utc()->toIso8601String(),
                ], $ip, $agent);
            }
            $this->notifications?->notifyPrimary($lockedStore, 'subscription_trial_started', 'Trial subscription dimulai', 'Trial aktif selama 7 hari.', ['dedupe_suffix' => (string) $subscription->id]);

            return $subscription->fresh('plan');
        });
    }

    public function canCreateQueue(Store $store): bool
    {
        $subscription = $this->currentSubscription($store);

        if ($subscription === null) {
            return ! $store->isExpired();
        }

        return in_array($subscription->status, ['trialing', 'active'], true)
            && ($subscription->current_period_end === null || $subscription->current_period_end->isFuture());
    }

    public function canOperate(Store $store): bool
    {
        $subscription = $this->currentSubscription($store);

        if ($subscription === null) {
            return ! $store->isExpired();
        }

        return in_array($subscription->status, ['trialing', 'active'], true)
            && ($subscription->current_period_end === null || $subscription->current_period_end->isFuture());
    }

    public function createPlan(array $data, ?User $actor = null, ?string $ip = null, ?string $agent = null): SubscriptionPlan
    {
        $plan = SubscriptionPlan::create($data);

        if ($actor !== null) {
            $this->audit->recordPlatform('subscription.plan_created', SubscriptionPlan::class, (int) $plan->id, $actor, [], $plan->toArray(), $ip, $agent);
        }

        return $plan;
    }

    public function updatePlan(SubscriptionPlan $plan, array $data, ?User $actor = null, ?string $ip = null, ?string $agent = null): SubscriptionPlan
    {
        $old = $plan->toArray();
        $plan->fill($data);
        $plan->save();

        if ($actor !== null) {
            $this->audit->recordPlatform('subscription.plan_updated', SubscriptionPlan::class, (int) $plan->id, $actor, $old, $plan->fresh()->toArray(), $ip, $agent);
        }

        return $plan->fresh();
    }

    public function deactivatePlan(SubscriptionPlan $plan, User $actor, ?string $ip = null, ?string $agent = null): SubscriptionPlan
    {
        $old = $plan->toArray();
        $plan->is_active = false;
        $plan->save();

        $this->audit->recordPlatform('subscription.plan_deactivated', SubscriptionPlan::class, (int) $plan->id, $actor, $old, $plan->fresh()->toArray(), $ip, $agent);

        return $plan->fresh();
    }

    public function createPaymentRequest(Store $store, SubscriptionPlan $plan, string $billingPeriod, User $actor, string $idempotencyKey, ?string $ip = null, ?string $agent = null): SubscriptionPayment
    {
        $idempotencyHash = hash('sha256', $idempotencyKey);

        $existing = SubscriptionPayment::withoutGlobalScope(TenantScope::class)
            ->where('store_id', $store->id)
            ->where('idempotency_key', $idempotencyHash)
            ->first();

        if ($existing !== null) {
            return $existing;
        }

        try {
            return DB::transaction(function () use ($store, $plan, $billingPeriod, $actor, $idempotencyHash, $ip, $agent): SubscriptionPayment {
                $lockedStore = Store::query()->whereKey($store->id)->lockForUpdate()->firstOrFail();
                $subscription = StoreSubscription::withoutGlobalScope(TenantScope::class)->where('store_id', $lockedStore->id)->where('is_current', true)->lockForUpdate()->first();

                $existingUnderLock = SubscriptionPayment::withoutGlobalScope(TenantScope::class)
                    ->where('store_id', $lockedStore->id)
                    ->where('idempotency_key', $idempotencyHash)
                    ->first();

                if ($existingUnderLock !== null) {
                    return $existingUnderLock->fresh(['plan', 'subscription']);
                }

                $periodStart = now();
                $periodEnd = $billingPeriod === 'yearly' ? now()->addYear() : now()->addMonth();

                $payment = new SubscriptionPayment;
                $payment->store_id = $lockedStore->id;
                $payment->subscription_id = $subscription?->id;
                $payment->plan_id = $plan->id;
                $payment->amount = $plan->price_amount;
                $payment->currency = $plan->currency;
                $payment->billing_period = $billingPeriod;
                $payment->period_start = $periodStart;
                $payment->period_end = $periodEnd;
                $payment->status = 'pending';
                $payment->idempotency_key = $idempotencyHash;
                $payment->submitted_by_user_id = $actor->id;
                for ($attempt = 0; $attempt < 5; $attempt++) {
                    $payment->invoice_number = $this->generateInvoiceNumber();

                    try {
                        $payment->save();
                        break;
                    } catch (\Illuminate\Database\QueryException $exception) {
                        if ($attempt === 4 || ! str_contains(strtolower($exception->getMessage()), 'invoice_number')) {
                            throw $exception;
                        }
                    }
                }

                $this->audit->record('subscription.payment_requested', $lockedStore, $actor, [], [
                    'payment_id' => $payment->id,
                    'plan_id' => $plan->id,
                    'amount' => (string) $payment->amount,
                    'invoice_number' => $payment->invoice_number,
                ], $ip, $agent);

                return $payment->fresh(['plan', 'subscription']);
            });
        } catch (\Illuminate\Database\QueryException $exception) {
            $existing = SubscriptionPayment::withoutGlobalScope(TenantScope::class)
                ->where('store_id', $store->id)
                ->where('idempotency_key', $idempotencyHash)
                ->first();

            if ($existing !== null) {
                return $existing;
            }

            throw $exception;
        }
    }

    public function submitProof(SubscriptionPayment $payment, string $disk, string $path, User $actor, ?string $ip = null, ?string $agent = null): SubscriptionPayment
    {
        return DB::transaction(function () use ($payment, $disk, $path, $actor, $ip, $agent): SubscriptionPayment {
            $locked = SubscriptionPayment::withoutGlobalScope(TenantScope::class)->whereKey($payment->id)->lockForUpdate()->firstOrFail();

            if ($locked->status !== 'pending') {
                throw ValidationException::withMessages(['payment' => 'Payment sudah diproses.']);
            }

            $locked->proof_disk = $disk;
            $locked->proof_path = $path;
            $locked->status = 'submitted';
            $locked->submitted_at = now();
            $locked->submitted_by_user_id = $actor->id;
            $locked->save();

            $store = Store::query()->whereKey($locked->store_id)->firstOrFail();
            $this->audit->record('subscription.payment_submitted', $store, $actor, [], [
                'payment_id' => $locked->id,
                'invoice_number' => $locked->invoice_number,
            ], $ip, $agent);
            $this->notifications?->notifyPrimary($store, 'subscription_payment_submitted', 'Bukti pembayaran dikirim', 'Bukti pembayaran sedang menunggu verifikasi Super Admin.', ['dedupe_suffix' => (string) $locked->id]);

            $locked->refresh();
            return $locked->load(['plan', 'subscription']);
        });
    }

    public function approvePayment(SubscriptionPayment $payment, User $actor, ?string $ip = null, ?string $agent = null): SubscriptionPayment
    {
        return DB::transaction(function () use ($payment, $actor, $ip, $agent): SubscriptionPayment {
            $locked = SubscriptionPayment::withoutGlobalScope(TenantScope::class)->whereKey($payment->id)->lockForUpdate()->firstOrFail();

            if ($locked->status === 'approved') {
                $locked->refresh();
            return $locked->load(['plan', 'subscription']);
            }

            if ($locked->status !== 'submitted') {
                throw ValidationException::withMessages(['payment' => 'Payment belum siap diverifikasi.']);
            }

            $store = Store::query()->whereKey($locked->store_id)->lockForUpdate()->firstOrFail();
            $subscription = StoreSubscription::withoutGlobalScope(TenantScope::class)->where('store_id', $store->id)->where('is_current', true)->lockForUpdate()->first();

            if ($subscription === null) {
                $subscription = new StoreSubscription;
                $subscription->store_id = $store->id;
                $subscription->status = 'trialing';
                $subscription->is_current = true;
                $subscription->trial_ends_at = now();
                $subscription->current_period_start = now();
                $subscription->current_period_end = now();
                $subscription->save();
            }

            $old = $subscription->toArray();
            $subscription->plan_id = $locked->plan_id;
            $subscription->status = 'active';
            $subscription->is_current = true;
            $subscription->current_period_start = $locked->period_start ?? now();
            $subscription->current_period_end = $locked->period_end ?? now()->addMonth();
            $subscription->cancelled_at = null;
            $subscription->suspended_at = null;
            $subscription->suspended_reason = null;
            $subscription->save();

            $locked->subscription_id = $subscription->id;
            $locked->status = 'approved';
            $locked->verified_by_user_id = $actor->id;
            $locked->verified_at = now();
            $locked->save();

            $store->expires_at = $subscription->current_period_end;
            $store->is_active = true;
            $store->save();

            $this->audit->record('subscription.payment_approved', $store, $actor, $old, [
                'subscription_id' => $subscription->id,
                'payment_id' => $locked->id,
                'plan_id' => $locked->plan_id,
                'period_end' => $subscription->current_period_end?->utc()->toIso8601String(),
            ], $ip, $agent);
            $this->notifications?->notifyPrimary($store, 'subscription_activated', 'Subscription aktif', 'Pembayaran disetujui dan subscription aktif.', ['dedupe_suffix' => (string) $locked->id]);

            $locked->refresh();
            return $locked->load(['plan', 'subscription']);
        });
    }

    public function rejectPayment(SubscriptionPayment $payment, string $reason, User $actor, ?string $ip = null, ?string $agent = null): SubscriptionPayment
    {
        return DB::transaction(function () use ($payment, $reason, $actor, $ip, $agent): SubscriptionPayment {
            $locked = SubscriptionPayment::withoutGlobalScope(TenantScope::class)->whereKey($payment->id)->lockForUpdate()->firstOrFail();

            if ($locked->status === 'approved') {
                throw ValidationException::withMessages(['payment' => 'Payment yang sudah disetujui tidak dapat ditolak.']);
            }

            $locked->status = 'rejected';
            $locked->verified_by_user_id = $actor->id;
            $locked->verified_at = now();
            $locked->rejection_reason = $reason;
            $locked->save();

            $store = Store::query()->whereKey($locked->store_id)->firstOrFail();
            $this->audit->record('subscription.payment_rejected', $store, $actor, [], [
                'payment_id' => $locked->id,
                'invoice_number' => $locked->invoice_number,
                'reason' => $reason,
            ], $ip, $agent);
            $this->notifications?->notifyPrimary($store, 'subscription_payment_rejected', 'Pembayaran ditolak', 'Alasan: '.$reason, ['dedupe_suffix' => (string) $locked->id]);

            $locked->refresh();
            return $locked->load(['plan', 'subscription']);
        });
    }

    public function extend(StoreSubscription $subscription, int $days, User $actor, ?string $reason = null, ?string $ip = null, ?string $agent = null): StoreSubscription
    {
        return DB::transaction(function () use ($subscription, $days, $actor, $reason, $ip, $agent): StoreSubscription {
            $locked = StoreSubscription::withoutGlobalScope(TenantScope::class)->whereKey($subscription->id)->lockForUpdate()->firstOrFail();
            $store = Store::query()->whereKey($locked->store_id)->lockForUpdate()->firstOrFail();
            $old = $locked->toArray();

            $base = $locked->current_period_end?->isFuture() ? $locked->current_period_end : now();
            $locked->current_period_end = $base->copy()->addDays($days);
            $locked->status = 'active';
            $locked->is_current = true;
            $locked->suspended_at = null;
            $locked->suspended_reason = null;
            $locked->granted_by_user_id = $actor->id;
            $locked->save();

            $store->expires_at = $locked->current_period_end;
            $store->is_active = true;
            $store->save();

            $this->audit->record('subscription.extended', $store, $actor, $old, [
                'subscription_id' => $locked->id,
                'days' => $days,
                'reason' => $reason,
                'new_period_end' => $locked->current_period_end?->utc()->toIso8601String(),
            ], $ip, $agent);
            $this->notifications?->notifyPrimary($store, 'subscription_extended', 'Subscription diperpanjang', 'Masa aktif diperpanjang '.$days.' hari.', ['dedupe_suffix' => (string) $locked->id.'-'.$days]);

            return $locked->fresh('plan');
        });
    }

    public function suspend(StoreSubscription $subscription, string $reason, User $actor, ?string $ip = null, ?string $agent = null): StoreSubscription
    {
        return DB::transaction(function () use ($subscription, $reason, $actor, $ip, $agent): StoreSubscription {
            $locked = StoreSubscription::withoutGlobalScope(TenantScope::class)->whereKey($subscription->id)->lockForUpdate()->firstOrFail();
            $store = Store::query()->whereKey($locked->store_id)->lockForUpdate()->firstOrFail();
            $old = $locked->toArray();

            $locked->status = 'suspended';
            $locked->suspended_at = now();
            $locked->suspended_reason = $reason;
            $locked->save();

            $store->is_active = false;
            $store->save();

            $this->audit->record('subscription.suspended', $store, $actor, $old, [
                'subscription_id' => $locked->id,
                'reason' => $reason,
            ], $ip, $agent);
            $this->notifications?->notifyPrimary($store, 'subscription_suspended', 'Subscription disuspend', $reason, ['dedupe_suffix' => (string) $locked->id]);

            return $locked->fresh('plan');
        });
    }

    public function reactivate(StoreSubscription $subscription, User $actor, ?string $ip = null, ?string $agent = null): StoreSubscription
    {
        return DB::transaction(function () use ($subscription, $actor, $ip, $agent): StoreSubscription {
            $locked = StoreSubscription::withoutGlobalScope(TenantScope::class)->whereKey($subscription->id)->lockForUpdate()->firstOrFail();
            $store = Store::query()->whereKey($locked->store_id)->lockForUpdate()->firstOrFail();
            $old = $locked->toArray();

            $locked->status = 'active';
            $locked->suspended_at = null;
            $locked->suspended_reason = null;
            if ($locked->current_period_end === null || $locked->current_period_end->isPast()) {
                $locked->current_period_start = now();
                $locked->current_period_end = now()->addMonth();
            }
            $locked->save();

            $store->is_active = true;
            $store->expires_at = $locked->current_period_end;
            $store->save();

            $this->audit->record('subscription.reactivated', $store, $actor, $old, [
                'subscription_id' => $locked->id,
            ], $ip, $agent);
            $this->notifications?->notifyPrimary($store, 'subscription_reactivated', 'Subscription diaktifkan kembali', 'Subscription aktif kembali.', ['dedupe_suffix' => (string) $locked->id]);

            return $locked->fresh('plan');
        });
    }

    public function limitValue(Store $store, string $key): ?int
    {
        $subscription = $this->currentSubscription($store);
        $plan = $subscription?->plan;

        if ($plan === null) {
            return null;
        }

        $limit = $plan->limits()->where('limit_key', $key)->first();

        return $limit?->limit_value;
    }

    private function generateInvoiceNumber(): string
    {
        for ($attempt = 0; $attempt < 5; $attempt++) {
            $candidate = 'INV-'.now()->format('Ymd').'-'.str_pad((string) random_int(1, 9999), 4, '0', STR_PAD_LEFT);

            if (! SubscriptionPayment::withoutGlobalScope(TenantScope::class)->where('invoice_number', $candidate)->exists()) {
                return $candidate;
            }
        }

        throw new \RuntimeException('Unable to generate invoice number.');
    }
}
