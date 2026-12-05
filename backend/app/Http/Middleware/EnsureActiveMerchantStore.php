<?php

namespace App\Http\Middleware;

use App\Models\Store;
use App\Models\User;
use App\Services\Subscription\SubscriptionService;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureActiveMerchantStore
{
    public function __construct(private readonly SubscriptionService $subscriptions) {}

    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if (! $user instanceof User || $user->role !== 'merchant' || $user->store_id === null) {
            abort(403, 'Akses toko tidak tersedia.');
        }

        $store = Store::query()
            ->whereKey($user->store_id)
            ->where('is_active', true)
            ->first();

        if ($store === null) {
            abort(403, 'Akses toko tidak tersedia.');
        }

        $subscription = $this->subscriptions->currentSubscription($store);
        $request->attributes->set('active_merchant_store', $store);
        $request->attributes->set('merchant_subscription', $subscription);

        return $next($request);
    }
}
