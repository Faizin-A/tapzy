<?php

namespace App\Console\Commands;

use App\Models\Store;
use App\Models\StoreSubscription;
use App\Services\Audit\AuditLogService;
use App\Services\Subscription\SubscriptionNotificationService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

class ProcessSubscriptionExpirations extends Command
{
    protected $signature = 'subscription:process-expirations';

    protected $description = 'Mark expired subscriptions, send expiry warnings, and notify primary merchants.';

    public function handle(SubscriptionNotificationService $notifications, AuditLogService $audit): int
    {
        $warningThreshold = now()->addDays(3);
        $endingCount = 0;
        $expiredCount = 0;

        StoreSubscription::query()
            ->where('is_current', true)
            ->whereIn('status', ['trialing', 'active'])
            ->whereNotNull('current_period_end')
            ->where('current_period_end', '>', now())
            ->where('current_period_end', '<=', $warningThreshold)
            ->with('store')
            ->chunkById(100, function ($subscriptions) use ($notifications, &$endingCount): void {
                foreach ($subscriptions as $subscription) {
                    if (! $subscription->store instanceof Store) {
                        continue;
                    }

                    $notifications->notifyPrimary(
                        $subscription->store,
                        'subscription_ending',
                        'Subscription akan berakhir',
                        'Masa aktif subscription akan berakhir pada '.optional($subscription->current_period_end)->format('d/m/Y').'.',
                        ['dedupe_suffix' => 'ending-'.$subscription->id.'-'.optional($subscription->current_period_end)->toDateString(), 'action' => 'subscription']
                    );
                    $endingCount++;
                }
            });

        StoreSubscription::query()
            ->where('is_current', true)
            ->whereIn('status', ['trialing', 'active'])
            ->whereNotNull('current_period_end')
            ->where('current_period_end', '<=', now())
            ->with('store')
            ->chunkById(100, function ($subscriptions) use ($notifications, $audit, &$expiredCount): void {
                foreach ($subscriptions as $subscription) {
                    DB::transaction(function () use ($subscription, $notifications, $audit, &$expiredCount): void {
                        $locked = StoreSubscription::query()->whereKey($subscription->id)->lockForUpdate()->first();

                        if ($locked === null
                            || ! $locked->is_current
                            || ! in_array($locked->status, ['trialing', 'active'], true)
                            || $locked->current_period_end === null
                            || $locked->current_period_end->isFuture()) {
                            return;
                        }

                        $old = $locked->toArray();
                        $locked->status = 'expired';
                        $locked->save();

                        $store = $locked->store;
                        if ($store instanceof Store) {
                            $audit->recordSystem('subscription.expired', $store, $old, [
                                'subscription_id' => $locked->id,
                                'period_end' => $locked->current_period_end?->utc()->toIso8601String(),
                            ], (int) $locked->id);
                            $notifications->notifyPrimary(
                                $store,
                                'subscription_expired',
                                'Subscription berakhir',
                                'Masa aktif subscription telah berakhir. Akses operasional diblokir sampai subscription diperpanjang.',
                                ['dedupe_suffix' => 'expired-'.$locked->id, 'action' => 'subscription']
                            );
                        }

                        $expiredCount++;
                    });
                }
            });

        $this->info('Processed '.$expiredCount.' expired and '.$endingCount.' ending subscriptions.');

        return self::SUCCESS;
    }
}
