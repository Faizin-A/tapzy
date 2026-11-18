<?php

namespace App\Console\Commands;

use App\Models\Store;
use App\Models\StoreSubscription;
use Illuminate\Console\Command;

class BackfillSubscriptionsFromStoreExpiry extends Command
{
    protected $signature = 'subscription:backfill-from-store-expiry {--dry-run}';

    protected $description = 'Report stores without subscriptions based on existing store expiry (dry-run by default).';

    public function handle(): int
    {
        $stores = Store::query()->whereDoesntHave('subscriptions', fn ($query) => $query->where('is_current', true))->get();

        $this->info('Stores without current subscription: '.$stores->count());

        foreach ($stores as $store) {
            $this->line(sprintf(
                'store_id=%d name=%s expires_at=%s',
                $store->id,
                $store->name,
                $store->expires_at?->toDateTimeString() ?? 'null'
            ));
        }

        $this->warn('Dry-run only. No subscription was created and no data was changed.');

        return self::SUCCESS;
    }
}
