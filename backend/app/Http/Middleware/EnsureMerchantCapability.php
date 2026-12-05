<?php

namespace App\Http\Middleware;

use App\Models\User;
use App\Services\Subscription\SubscriptionService;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureMerchantCapability
{
    public function __construct(private readonly SubscriptionService $subscriptions) {}

    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();
        $store = $request->attributes->get('active_merchant_store');
        if (! $user instanceof User || $store === null || ! $this->subscriptions->canOperate($store)) {
            abort(403, 'Subscription toko tidak memiliki operational capability.');
        }

        return $next($request);
    }
}
