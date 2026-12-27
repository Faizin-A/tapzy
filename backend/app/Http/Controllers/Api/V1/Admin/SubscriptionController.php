<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\Subscription\ActivateSubscriptionRequest;
use App\Http\Requests\Admin\Subscription\ExtendSubscriptionRequest;
use App\Http\Requests\Admin\Subscription\SuspendSubscriptionRequest;
use App\Models\Store;
use App\Models\StoreSubscription;
use App\Models\SubscriptionPayment;
use App\Models\SubscriptionPlan;
use App\Services\Subscription\SubscriptionService;
use Illuminate\Http\Request;

class SubscriptionController extends Controller
{
    public function __construct(private readonly SubscriptionService $service) {}

    public function index(Request $request)
    {
        $query = StoreSubscription::query()
            ->with([
                'store',
                'plan',
                'payments' => fn ($payments) => $payments->where('status', 'approved')->orderByDesc('id'),
            ])
            ->orderByDesc('id');

        if ($request->filled('status')) {
            $query->where('status', $request->string('status'));
        }

        if ($request->filled('store_id')) {
            $query->where('store_id', (int) $request->input('store_id'));
        }

        if ($request->filled('search')) {
            $search = (string) $request->input('search');
            $query->whereHas('store', fn ($store) => $store->where('name', 'like', '%'.$search.'%'));
        }

        if ($request->boolean('current_only')) {
            $query->where('is_current', true);
        }

        return $query->paginate((int) $request->input('per_page', 20));
    }

    public function show(StoreSubscription $subscription)
    {
        $subscription->load(['store', 'plan', 'payments.plan']);

        $history = StoreSubscription::query()
            ->where('store_id', $subscription->store_id)
            ->with('plan')
            ->orderByDesc('id')
            ->get();

        $payments = SubscriptionPayment::query()
            ->where('store_id', $subscription->store_id)
            ->with('plan')
            ->orderByDesc('id')
            ->limit(50)
            ->get();

        $pending = SubscriptionPayment::query()
            ->where('store_id', $subscription->store_id)
            ->whereIn('status', ['pending', 'submitted'])
            ->with('plan')
            ->first();

        return response()->json([
            'success' => true,
            'data' => [
                'subscription' => $subscription,
                'history' => $history,
                'payments' => $payments,
                'pending_payment' => $pending,
            ],
        ]);
    }

    public function startTrial(Request $request, Store $store)
    {
        $actor = $request->user();
        $subscription = $this->service->startTrial($store, $actor, $request->ip(), $request->userAgent());

        return response()->json(['success' => true, 'data' => $subscription]);
    }

    public function activate(ActivateSubscriptionRequest $request, Store $store)
    {
        $plan = SubscriptionPlan::query()->findOrFail($request->validated('plan_id'));
        $subscription = $this->service->activateManually(
            $store,
            $plan,
            $request->validated('billing_period'),
            $request->user(),
            $request->validated('reason'),
            $request->ip(),
            $request->userAgent(),
        );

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
