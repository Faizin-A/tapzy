<?php

namespace App\Services\Subscription;

use App\Models\Scopes\TenantScope;
use App\Models\Store;
use App\Models\StoreSubscription;
use App\Models\SubscriptionPayment;
use App\Models\SubscriptionPlan;
use App\Models\User;
use App\Services\Audit\AuditLogService;
use Illuminate\Database\QueryException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;

class SubscriptionService
{
    private const BILLING_PERIODS = ['monthly', 'yearly'];

    public function __construct(private readonly AuditLogService $audit, private readonly ?SubscriptionNotificationService $notifications = null) {}

    public function currentSubscription(Store $store): ?StoreSubscription
    {
        if (! Schema::hasTable('store_subscriptions')) {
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
            $existing = StoreSubscription::withoutGlobalScope(TenantScope::class)
                ->where('store_id', $lockedStore->id)
                ->where('is_current', true)
                ->lockForUpdate()
                ->first();

            if ($existing !== null && in_array($existing->status, ['trialing', 'active'], true)) {
                if ($existing->isActive()) {
                    return $existing->fresh('plan');
                }

                $existing->status = 'expired';
                $existing->save();
            }

            if ($lockedStore->trial_used_at !== null) {
                throw ValidationException::withMessages(['trial' => 'Trial sudah pernah digunakan untuk toko ini.']);
            }

            if ($existing !== null && $actor?->role !== 'super_admin') {
                throw ValidationException::withMessages(['trial' => 'Trial tidak dapat dimulai karena toko sudah memiliki subscription.']);
            }

            if ($existing !== null) {
                $existing->is_current = null;
                $existing->save();
            }

            $start = now();
            $end = $start->copy()->addDays(7);

            $subscription = new StoreSubscription;
            $subscription->store_id = $lockedStore->id;
            $subscription->plan_id = null;
            $subscription->status = 'trialing';
            $subscription->is_current = true;
            $subscription->trial_ends_at = $end;
            $subscription->current_period_start = $start;
            $subscription->current_period_end = $end;
            $subscription->save();

            $lockedStore->trial_used_at = $start;
            $lockedStore->save();

            if ($actor !== null) {
                $this->audit->record('subscription.trial_started', $lockedStore, $actor, [], [
                    'subscription_id' => $subscription->id,
                    'trial_ends_at' => $subscription->trial_ends_at?->utc()->toIso8601String(),
                ], $ip, $agent);
            }
            $this->notifications?->notifyPrimary($lockedStore, 'subscription_trial_started', 'Trial subscription dimulai', 'Trial aktif selama 7 hari.', ['dedupe_suffix' => (string) $subscription->id, 'action' => 'subscription']);

            return $subscription->fresh('plan');
        });
    }

    public function canCreateQueue(Store $store): bool
    {
        return $this->canOperate($store);
    }

    public function canOperate(Store $store): bool
    {
        $subscription = $this->currentSubscription($store);

        if ($subscription === null) {
            return false;
        }

        return $subscription->isActive() && $store->is_active && ! $store->trashed();
    }

    public function createPlan(array $data, ?User $actor = null, ?string $ip = null, ?string $agent = null): SubscriptionPlan
    {
        $data['billing_period'] ??= 'monthly';
        $data['price_amount'] ??= 0;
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
        $this->assertBillingPeriod($billingPeriod);

        if (! $plan->is_active) {
            throw ValidationException::withMessages(['plan_id' => 'Paket subscription tidak aktif.']);
        }

        $amount = $plan->priceForPeriod($billingPeriod);

        if ($amount <= 0) {
            throw ValidationException::withMessages(['billing_period' => 'Harga paket untuk periode ini belum diatur.']);
        }

        $idempotencyHash = hash('sha256', $idempotencyKey);

        $existing = SubscriptionPayment::withoutGlobalScope(TenantScope::class)
            ->where('store_id', $store->id)
            ->where('idempotency_key', $idempotencyHash)
            ->first();

        if ($existing !== null) {
            return $this->resolvePaymentReplay($existing, $plan, $billingPeriod);
        }

        try {
            return DB::transaction(function () use ($store, $plan, $billingPeriod, $amount, $actor, $idempotencyHash, $ip, $agent): SubscriptionPayment {
                $lockedStore = Store::query()->whereKey($store->id)->lockForUpdate()->firstOrFail();
                $subscription = StoreSubscription::withoutGlobalScope(TenantScope::class)
                    ->where('store_id', $lockedStore->id)
                    ->where('is_current', true)
                    ->lockForUpdate()
                    ->first();

                $existingUnderLock = SubscriptionPayment::withoutGlobalScope(TenantScope::class)
                    ->where('store_id', $lockedStore->id)
                    ->where('idempotency_key', $idempotencyHash)
                    ->first();

                if ($existingUnderLock !== null) {
                    return $this->resolvePaymentReplay($existingUnderLock, $plan, $billingPeriod);
                }

                $pending = SubscriptionPayment::withoutGlobalScope(TenantScope::class)
                    ->where('store_id', $lockedStore->id)
                    ->whereIn('status', ['pending', 'submitted'])
                    ->lockForUpdate()
                    ->first();

                if ($pending !== null) {
                    if ((int) $pending->plan_id === (int) $plan->id && $pending->billing_period === $billingPeriod) {
                        return $pending->fresh(['plan', 'subscription']);
                    }

                    throw ValidationException::withMessages(['payment' => 'Masih ada invoice pending aktif untuk toko ini. Selesaikan atau batalkan invoice tersebut terlebih dahulu.']);
                }

                $payment = new SubscriptionPayment;
                $payment->store_id = $lockedStore->id;
                $payment->subscription_id = $subscription?->id;
                $payment->plan_id = $plan->id;
                $payment->amount = number_format($amount, 2, '.', '');
                $payment->currency = $plan->currency;
                $payment->billing_period = $billingPeriod;
                $payment->period_start = null;
                $payment->period_end = null;
                $payment->status = 'pending';
                $payment->idempotency_key = $idempotencyHash;
                $payment->submitted_by_user_id = $actor->id;
                for ($attempt = 0; $attempt < 5; $attempt++) {
                    $payment->invoice_number = $this->generateInvoiceNumber();

                    try {
                        $payment->save();
                        break;
                    } catch (QueryException $exception) {
                        if ($attempt === 4 || ! str_contains(strtolower($exception->getMessage()), 'invoice_number')) {
                            throw $exception;
                        }
                    }
                }

                $this->audit->record('subscription.payment_requested', $lockedStore, $actor, [], [
                    'payment_id' => $payment->id,
                    'plan_id' => $plan->id,
                    'amount' => (string) $payment->amount,
                    'billing_period' => $billingPeriod,
                    'invoice_number' => $payment->invoice_number,
                ], $ip, $agent);

                return $payment->fresh(['plan', 'subscription']);
            });
        } catch (QueryException $exception) {
            $existing = SubscriptionPayment::withoutGlobalScope(TenantScope::class)
                ->where('store_id', $store->id)
                ->where('idempotency_key', $idempotencyHash)
                ->first();

            if ($existing !== null) {
                return $this->resolvePaymentReplay($existing, $plan, $billingPeriod);
            }

            throw $exception;
        }
    }

    public function submitProof(SubscriptionPayment $payment, string $disk, string $path, User $actor, ?string $ip = null, ?string $agent = null): SubscriptionPayment
    {
        $oldDisk = null;
        $oldPath = null;

        $updated = DB::transaction(function () use ($payment, $disk, $path, $actor, $ip, $agent, &$oldDisk, &$oldPath): SubscriptionPayment {
            $storeId = (int) SubscriptionPayment::withoutGlobalScope(TenantScope::class)->whereKey($payment->id)->value('store_id');
            $store = Store::query()->whereKey($storeId)->lockForUpdate()->firstOrFail();
            $locked = SubscriptionPayment::withoutGlobalScope(TenantScope::class)->whereKey($payment->id)->lockForUpdate()->firstOrFail();

            if (! in_array($locked->status, ['pending', 'submitted'], true)) {
                throw ValidationException::withMessages(['payment' => 'Payment sudah diproses dan bukti tidak dapat diubah.']);
            }

            $oldDisk = $locked->proof_disk;
            $oldPath = $locked->proof_path;

            $locked->proof_disk = $disk;
            $locked->proof_path = $path;
            $locked->status = 'submitted';
            $locked->submitted_at = now();
            $locked->submitted_by_user_id = $actor->id;
            $locked->save();

            $this->audit->record('subscription.payment_submitted', $store, $actor, [], [
                'payment_id' => $locked->id,
                'invoice_number' => $locked->invoice_number,
            ], $ip, $agent);
            $this->notifications?->notifyPrimary($store, 'subscription_payment_submitted', 'Bukti pembayaran dikirim', 'Bukti pembayaran sedang menunggu verifikasi Super Admin.', ['dedupe_suffix' => (string) $locked->id, 'action' => 'subscription']);

            $locked->refresh();

            return $locked->load(['plan', 'subscription']);
        });

        if (is_string($oldPath) && $oldPath !== '' && ($oldPath !== $path || $oldDisk !== $disk)) {
            $resolvedOldDisk = is_string($oldDisk) && $oldDisk !== '' ? $oldDisk : 'local';
            $stillReferenced = SubscriptionPayment::withoutGlobalScope(TenantScope::class)
                ->where('proof_path', $oldPath)
                ->where(function ($query) use ($resolvedOldDisk): void {
                    $query->where('proof_disk', $resolvedOldDisk);
                    if ($resolvedOldDisk === 'local') {
                        $query->orWhereNull('proof_disk');
                    }
                })
                ->exists();

            if (! $stillReferenced && config('filesystems.disks.'.$resolvedOldDisk) !== null) {
                try {
                    Storage::disk($resolvedOldDisk)->delete($oldPath);
                } catch (\Throwable) {
                }
            }
        }

        return $updated;
    }

    public function approvePayment(SubscriptionPayment $payment, User $actor, ?string $ip = null, ?string $agent = null): SubscriptionPayment
    {
        return DB::transaction(function () use ($payment, $actor, $ip, $agent): SubscriptionPayment {
            $storeId = (int) SubscriptionPayment::withoutGlobalScope(TenantScope::class)->whereKey($payment->id)->value('store_id');
            $store = Store::query()->whereKey($storeId)->lockForUpdate()->firstOrFail();
            $locked = SubscriptionPayment::withoutGlobalScope(TenantScope::class)->whereKey($payment->id)->lockForUpdate()->firstOrFail();

            if ($locked->status === 'approved') {
                return $locked->load(['plan', 'subscription']);
            }

            if ($locked->status !== 'submitted') {
                throw ValidationException::withMessages(['payment' => 'Payment belum siap diverifikasi.']);
            }

            $subscription = StoreSubscription::withoutGlobalScope(TenantScope::class)
                ->where('store_id', $store->id)
                ->where('is_current', true)
                ->lockForUpdate()
                ->first();
            $old = $subscription?->toArray() ?? [];

            if ($subscription !== null) {
                $subscription->is_current = null;
                $subscription->save();
            }

            $periodStart = now();
            $periodEnd = $this->periodEnd($periodStart, $locked->billing_period);

            $subscription = new StoreSubscription;
            $subscription->store_id = $store->id;
            $subscription->plan_id = $locked->plan_id;
            $subscription->status = 'active';
            $subscription->is_current = true;
            $subscription->trial_ends_at = null;
            $subscription->current_period_start = $periodStart;
            $subscription->current_period_end = $periodEnd;
            $subscription->granted_by_user_id = $actor->id;
            $subscription->save();

            $locked->subscription_id = $subscription->id;
            $locked->period_start = $periodStart;
            $locked->period_end = $periodEnd;
            $locked->status = 'approved';
            $locked->verified_by_user_id = $actor->id;
            $locked->verified_at = now();
            $locked->save();

            $this->audit->record('subscription.payment_approved', $store, $actor, $old, [
                'subscription_id' => $subscription->id,
                'payment_id' => $locked->id,
                'plan_id' => $locked->plan_id,
                'billing_period' => $locked->billing_period,
                'period_start' => $subscription->current_period_start?->utc()->toIso8601String(),
                'period_end' => $subscription->current_period_end?->utc()->toIso8601String(),
            ], $ip, $agent);
            $this->notifications?->notifyPrimary($store, 'subscription_activated', 'Subscription aktif', 'Pembayaran disetujui dan subscription aktif.', ['dedupe_suffix' => (string) $locked->id, 'action' => 'subscription']);

            return $locked->load(['plan', 'subscription']);
        });
    }

    public function rejectPayment(SubscriptionPayment $payment, string $reason, User $actor, ?string $ip = null, ?string $agent = null): SubscriptionPayment
    {
        return DB::transaction(function () use ($payment, $reason, $actor, $ip, $agent): SubscriptionPayment {
            $storeId = (int) SubscriptionPayment::withoutGlobalScope(TenantScope::class)->whereKey($payment->id)->value('store_id');
            $store = Store::query()->whereKey($storeId)->lockForUpdate()->firstOrFail();
            $locked = SubscriptionPayment::withoutGlobalScope(TenantScope::class)->whereKey($payment->id)->lockForUpdate()->firstOrFail();

            if ($locked->status === 'approved') {
                throw ValidationException::withMessages(['payment' => 'Payment yang sudah disetujui tidak dapat ditolak.']);
            }

            if ($locked->status === 'cancelled') {
                throw ValidationException::withMessages(['payment' => 'Payment yang sudah dibatalkan tidak dapat ditolak.']);
            }

            if ($locked->status === 'rejected') {
                return $locked->load(['plan', 'subscription']);
            }

            $locked->status = 'rejected';
            $locked->verified_by_user_id = $actor->id;
            $locked->verified_at = now();
            $locked->rejection_reason = $reason;
            $locked->save();

            $this->audit->record('subscription.payment_rejected', $store, $actor, [], [
                'payment_id' => $locked->id,
                'invoice_number' => $locked->invoice_number,
                'reason' => $reason,
            ], $ip, $agent);
            $this->notifications?->notifyPrimary($store, 'subscription_payment_rejected', 'Pembayaran ditolak', 'Alasan: '.$reason, ['dedupe_suffix' => (string) $locked->id, 'action' => 'subscription']);

            return $locked->load(['plan', 'subscription']);
        });
    }

    public function cancelPayment(SubscriptionPayment $payment, User $actor, ?string $ip = null, ?string $agent = null): SubscriptionPayment
    {
        return DB::transaction(function () use ($payment, $actor, $ip, $agent): SubscriptionPayment {
            $storeId = (int) SubscriptionPayment::withoutGlobalScope(TenantScope::class)->whereKey($payment->id)->value('store_id');
            $store = Store::query()->whereKey($storeId)->lockForUpdate()->firstOrFail();
            $locked = SubscriptionPayment::withoutGlobalScope(TenantScope::class)->whereKey($payment->id)->lockForUpdate()->firstOrFail();

            if ($locked->status === 'cancelled') {
                return $locked->load(['plan', 'subscription']);
            }

            if ($locked->status !== 'pending') {
                throw ValidationException::withMessages(['payment' => 'Hanya invoice berstatus pending yang dapat dibatalkan oleh merchant.']);
            }

            $old = ['status' => $locked->status];
            $locked->status = 'cancelled';
            $locked->rejection_reason = 'Dibatalkan oleh merchant.';
            $locked->save();

            $this->audit->record('subscription.payment_cancelled', $store, $actor, $old, [
                'payment_id' => $locked->id,
                'invoice_number' => $locked->invoice_number,
                'status' => 'cancelled',
            ], $ip, $agent);

            return $locked->load(['plan', 'subscription']);
        });
    }

    public function extend(StoreSubscription $subscription, int $days, User $actor, ?string $reason = null, ?string $ip = null, ?string $agent = null): StoreSubscription
    {
        return DB::transaction(function () use ($subscription, $days, $actor, $reason, $ip, $agent): StoreSubscription {
            $storeId = (int) $subscription->store_id;
            $store = Store::query()->whereKey($storeId)->lockForUpdate()->firstOrFail();
            $locked = StoreSubscription::withoutGlobalScope(TenantScope::class)->whereKey($subscription->id)->lockForUpdate()->firstOrFail();

            if (! $locked->is_current) {
                throw ValidationException::withMessages(['subscription' => 'Hanya subscription aktif saat ini yang dapat diperpanjang.']);
            }

            if ($locked->status === 'suspended') {
                throw ValidationException::withMessages(['subscription' => 'Reactivate subscription sebelum memperpanjang masa aktif.']);
            }

            $old = $locked->toArray();
            $isTrial = $locked->status === 'trialing';

            if ($locked->current_period_start === null) {
                $locked->current_period_start = now();
            }

            $base = $locked->current_period_end?->isFuture() ? $locked->current_period_end : now();
            $newEnd = $base->copy()->addDays($days);

            $locked->current_period_end = $newEnd;
            $locked->is_current = true;
            $locked->granted_by_user_id = $actor->id;

            if ($isTrial) {
                $locked->status = 'trialing';
                $locked->trial_ends_at = $newEnd;
            } else {
                $locked->status = 'active';
                $locked->trial_ends_at = null;
                $locked->cancelled_at = null;
            }

            $locked->suspended_at = null;
            $locked->suspended_reason = null;
            $locked->save();

            $this->audit->record('subscription.extended', $store, $actor, $old, [
                'subscription_id' => $locked->id,
                'days' => $days,
                'reason' => $reason,
                'new_period_end' => $locked->current_period_end?->utc()->toIso8601String(),
            ], $ip, $agent);
            $this->notifications?->notifyPrimary($store, 'subscription_extended', 'Subscription diperpanjang', 'Masa aktif diperpanjang '.$days.' hari.', ['dedupe_suffix' => (string) $locked->id.'-'.$days.'-'.now()->timestamp, 'action' => 'subscription']);

            return $locked->fresh('plan');
        });
    }

    public function suspend(StoreSubscription $subscription, string $reason, User $actor, ?string $ip = null, ?string $agent = null): StoreSubscription
    {
        return DB::transaction(function () use ($subscription, $reason, $actor, $ip, $agent): StoreSubscription {
            $storeId = (int) $subscription->store_id;
            $store = Store::query()->whereKey($storeId)->lockForUpdate()->firstOrFail();
            $locked = StoreSubscription::withoutGlobalScope(TenantScope::class)->whereKey($subscription->id)->lockForUpdate()->firstOrFail();

            if (! $locked->is_current) {
                throw ValidationException::withMessages(['subscription' => 'Hanya subscription aktif saat ini yang dapat disuspend.']);
            }

            if ($locked->status === 'suspended') {
                return $locked->fresh('plan');
            }

            $old = $locked->toArray();
            $locked->status = 'suspended';
            $locked->suspended_at = now();
            $locked->suspended_reason = $reason;
            $locked->save();

            $this->audit->record('subscription.suspended', $store, $actor, $old, [
                'subscription_id' => $locked->id,
                'reason' => $reason,
            ], $ip, $agent);
            $this->notifications?->notifyPrimary($store, 'subscription_suspended', 'Subscription disuspend', $reason, ['dedupe_suffix' => (string) $locked->id.'-'.now()->timestamp, 'action' => 'subscription']);

            return $locked->fresh('plan');
        });
    }

    public function reactivate(StoreSubscription $subscription, User $actor, ?string $ip = null, ?string $agent = null): StoreSubscription
    {
        return DB::transaction(function () use ($subscription, $actor, $ip, $agent): StoreSubscription {
            $storeId = (int) $subscription->store_id;
            $store = Store::query()->whereKey($storeId)->lockForUpdate()->firstOrFail();
            $locked = StoreSubscription::withoutGlobalScope(TenantScope::class)->whereKey($subscription->id)->lockForUpdate()->firstOrFail();

            if (! $locked->is_current) {
                throw ValidationException::withMessages(['subscription' => 'Hanya subscription aktif saat ini yang dapat direactivate.']);
            }

            if (in_array($locked->status, ['trialing', 'active'], true)) {
                return $locked->fresh('plan');
            }

            if ($locked->status !== 'suspended') {
                throw ValidationException::withMessages(['subscription' => 'Subscription tidak dapat direactivate dari status ini.']);
            }

            if ($locked->current_period_end === null || $locked->current_period_end->isPast()) {
                throw ValidationException::withMessages(['subscription' => 'Periode subscription sudah berakhir. Gunakan pembayaran baru atau aktivasi administratif.']);
            }

            $old = $locked->toArray();
            $locked->status = $locked->plan_id === null ? 'trialing' : 'active';
            $locked->suspended_at = null;
            $locked->suspended_reason = null;
            $locked->save();

            $this->audit->record('subscription.reactivated', $store, $actor, $old, [
                'subscription_id' => $locked->id,
                'period_end' => $locked->current_period_end?->utc()->toIso8601String(),
            ], $ip, $agent);
            $this->notifications?->notifyPrimary($store, 'subscription_reactivated', 'Subscription diaktifkan kembali', 'Subscription aktif kembali dengan sisa periode yang tersedia.', ['dedupe_suffix' => (string) $locked->id.'-'.now()->timestamp, 'action' => 'subscription']);

            return $locked->fresh('plan');
        });
    }

    public function activateManually(Store $store, SubscriptionPlan $plan, string $billingPeriod, User $actor, ?string $reason = null, ?string $ip = null, ?string $agent = null): StoreSubscription
    {
        $this->assertBillingPeriod($billingPeriod);

        if (! $plan->is_active) {
            throw ValidationException::withMessages(['plan_id' => 'Paket subscription tidak aktif.']);
        }

        return DB::transaction(function () use ($store, $plan, $billingPeriod, $actor, $reason, $ip, $agent): StoreSubscription {
            $lockedStore = Store::query()->whereKey($store->id)->lockForUpdate()->firstOrFail();
            $current = StoreSubscription::withoutGlobalScope(TenantScope::class)
                ->where('store_id', $lockedStore->id)
                ->where('is_current', true)
                ->lockForUpdate()
                ->first();
            $old = $current?->toArray() ?? [];

            if ($current !== null) {
                $current->is_current = null;
                $current->save();
            }

            $start = now();
            $subscription = new StoreSubscription;
            $subscription->store_id = $lockedStore->id;
            $subscription->plan_id = $plan->id;
            $subscription->status = 'active';
            $subscription->is_current = true;
            $subscription->trial_ends_at = null;
            $subscription->current_period_start = $start;
            $subscription->current_period_end = $this->periodEnd($start, $billingPeriod);
            $subscription->granted_by_user_id = $actor->id;
            $subscription->save();

            $this->audit->record('subscription.activated_manually', $lockedStore, $actor, $old, [
                'subscription_id' => $subscription->id,
                'plan_id' => $plan->id,
                'billing_period' => $billingPeriod,
                'reason' => $reason,
                'period_start' => $subscription->current_period_start?->utc()->toIso8601String(),
                'period_end' => $subscription->current_period_end?->utc()->toIso8601String(),
            ], $ip, $agent);
            $this->notifications?->notifyPrimary($lockedStore, 'subscription_activated', 'Subscription aktif', 'Subscription diaktifkan oleh Super Admin.', ['dedupe_suffix' => (string) $subscription->id, 'action' => 'subscription']);

            return $subscription->fresh('plan');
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

    private function assertBillingPeriod(string $billingPeriod): void
    {
        if (! in_array($billingPeriod, self::BILLING_PERIODS, true)) {
            throw ValidationException::withMessages(['billing_period' => 'Periode billing tidak valid.']);
        }
    }

    private function periodEnd(Carbon $start, string $billingPeriod): Carbon
    {
        return $start->copy()->addMonthsNoOverflow($billingPeriod === 'yearly' ? 12 : 1);
    }

    private function resolvePaymentReplay(SubscriptionPayment $payment, SubscriptionPlan $plan, string $billingPeriod): SubscriptionPayment
    {
        if ((int) $payment->plan_id !== (int) $plan->id || $payment->billing_period !== $billingPeriod) {
            throw ValidationException::withMessages(['idempotency_key' => 'Idempotency key sudah digunakan untuk invoice dengan paket atau periode berbeda.']);
        }

        return $payment->fresh(['plan', 'subscription']);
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
