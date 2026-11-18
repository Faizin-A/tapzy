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
            ->notExpired()
            ->first();

        if ($store === null) {
            abort(403, 'Akses toko tidak tersedia.');
        }

        $subscription = $this->subscriptions->currentSubscription($store);
        if ($subscription !== null) {
            if (in_array($subscription->status, ['suspended', 'cancelled'], true)) {
                abort(403, 'Subscription toko tidak aktif.');
            }

            if ($subscription->status === 'expired' && ! in_array($request->method(), ['GET', 'HEAD', 'OPTIONS'], true)) {
                abort(403, 'Subscription toko telah berakhir.');
            }
        }

        $request->attributes->set('active_merchant_store', $store);
        $request->attributes->set('merchant_subscription', $subscription);

        return $next($request);
    }
}
