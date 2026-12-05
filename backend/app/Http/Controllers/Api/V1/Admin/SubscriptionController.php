<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\Subscription\ExtendSubscriptionRequest;
use App\Http\Requests\Admin\Subscription\SuspendSubscriptionRequest;
use App\Models\Store;
use App\Models\StoreSubscription;
use App\Services\Subscription\SubscriptionService;
use Illuminate\Http\Request;

class SubscriptionController extends Controller
{
    public function __construct(private readonly SubscriptionService $service) {}

    public function index(Request $request)
    {
        $query = StoreSubscription::query()->with(['store', 'plan'])->orderByDesc('id');
        if ($request->filled('status')) {
            $query->where('status', $request->string('status'));
        }

        return $query->paginate((int) $request->input('per_page', 20));
    }

    public function show(StoreSubscription $subscription)
    {
        return $subscription->load(['store', 'plan', 'payments']);
    }

    public function startTrial(Request $request, Store $store)
    {
        $actor = $request->user();
        $subscription = $this->service->startTrial($store, $actor, $request->ip(), $request->userAgent());

        return response()->json(['success' => true, 'data' => $subscription]);
    }

    public function extend(ExtendSubscriptionRequest $request, StoreSubscription $subscription)
    {
        $actor = $request->user();
        $updated = $this->service->extend($subscription, (int) $request->validated('days'), $actor, $request->validated('reason'), $request->ip(), $request->userAgent());

        return response()->json(['success' => true, 'data' => $updated]);
    }

    public function suspend(SuspendSubscriptionRequest $request, StoreSubscription $subscription)
    {
        $actor = $request->user();
        $updated = $this->service->suspend($subscription, $request->validated('reason'), $actor, $request->ip(), $request->userAgent());

        return response()->json(['success' => true, 'data' => $updated]);
    }

    public function reactivate(Request $request, StoreSubscription $subscription)
    {
        $actor = $request->user();
        $updated = $this->service->reactivate($subscription, $actor, $request->ip(), $request->userAgent());

        return response()->json(['success' => true, 'data' => $updated]);
    }
}
