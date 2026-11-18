<?php

use App\Models\Store;
use App\Models\User;
use App\Support\TenantContext;
use Illuminate\Support\Facades\Broadcast;

Broadcast::channel('stores.{storeId}.queues', function (User $user, string $storeId): bool {
    if (! ctype_digit($storeId)) {
        return false;
    }

    $storeId = (int) $storeId;
    $activeStore = request()->attributes->get('active_merchant_store');

    return $activeStore instanceof Store
        && (int) $activeStore->getKey() === $storeId
        && (int) $user->store_id === $storeId
        && app(TenantContext::class)->storeId() === $storeId;
});

// Customer updates use a public invalidation channel. Public channels do not
// require an authorization callback or merchant authentication.
