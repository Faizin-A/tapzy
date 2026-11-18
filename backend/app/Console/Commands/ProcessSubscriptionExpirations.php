<?php

namespace App\Console\Commands;

use App\Models\Store;
use App\Models\StoreSubscription;
use App\Services\Subscription\SubscriptionNotificationService;
use Illuminate\Console\Command;

class ProcessSubscriptionExpirations extends Command
{
    protected $signature = 'subscription:process-expirations';

    protected $description = 'Mark expired subscriptions, send expiry warnings, and notify primary merchants.';

    public function handle(SubscriptionNotificationService $notifications): int
    {
        $warningThreshold = now()->addDays(3);

        $ending = StoreSubscription::query()
            ->whereIn('status', ['trialing', 'active'])
            ->whereNotNull('current_period_end')
            ->where('current_period_end', '>=', now())
            ->where('current_period_end', '<=', $warningThreshold)
            ->with('store')
            ->get();

        foreach ($ending as $subscription) {
            if ($subscription->store instanceof Store) {
                $notifications->notifyPrimary(
                    $subscription->store,
                    'subscription_ending',
                    'Subscription akan berakhir',
                    'Masa aktif subscription akan berakhir pada '.optional($subscription->current_period_end)->format('d/m/Y').'.',
                    ['dedupe_suffix' => 'ending-'.$subscription->id.'-'.optional($subscription->current_period_end)->toDateString()]
                );
            }
        }

        $expired = StoreSubscription::query()
            ->whereIn('status', ['trialing', 'active'])
            ->whereNotNull('current_period_end')
            ->where('current_period_end', '<', now())
            ->with('store')
            ->get();

        foreach ($expired as $subscription) {
            $subscription->status = 'expired';
            $subscription->is_current = true;
            $subscription->save();

            if ($subscription->store instanceof Store) {
                $notifications->notifyPrimary(
                    $subscription->store,
                    'subscription_expired',
                    'Subscription berakhir',
                    'Masa aktif subscription telah berakhir.',
                    ['dedupe_suffix' => 'expired-'.$subscription->id]
                );
            }
        }

        $this->info('Processed '.$expired->count().' expired and '.$ending->count().' ending subscriptions.');

        return self::SUCCESS;
    }
}
