<?php

namespace App\Http\Controllers\Api\V1\Merchant;

use App\Http\Controllers\Controller;
use App\Http\Requests\Merchant\Subscription\CreatePaymentRequest;
use App\Http\Requests\Merchant\Subscription\UploadProofRequest;
use App\Models\Store;
use App\Models\SubscriptionPayment;
use App\Models\SubscriptionPlan;
use App\Services\Subscription\SubscriptionService;
use Illuminate\Http\Request;

class SubscriptionController extends Controller
{
    public function __construct(private readonly SubscriptionService $service) {}

    private function store(Request $request): Store
    {
        $store = $request->attributes->get('active_merchant_store');
        abort_unless($store instanceof Store, 403);

        return $store;
    }

    public function show(Request $request)
    {
        $store = $this->store($request);

        return response()->json([
            'success' => true,
            'data' => [
                'store' => $store->only(['id', 'name', 'is_active', 'expires_at']),
                'subscription' => $this->service->currentSubscription($store),
                'can_operate' => $this->service->canOperate($store),
            ],
        ]);
    }

    public function plans()
    {
        return SubscriptionPlan::query()->where('is_active', true)->with('limits')->orderBy('sort_order')->orderBy('id')->get();
    }

    public function createPayment(CreatePaymentRequest $request)
    {
        $store = $this->store($request);
        $plan = SubscriptionPlan::query()->where('is_active', true)->findOrFail($request->validated('plan_id'));
        $actor = $request->user();
        $payment = $this->service->createPaymentRequest($store, $plan, $request->validated('billing_period'), $actor, $request->validated('idempotency_key'), $request->ip(), $request->userAgent());

        return response()->json(['success' => true, 'data' => $payment], 201);
    }

    public function uploadProof(UploadProofRequest $request, SubscriptionPayment $payment)
    {
        $store = $this->store($request);
        abort_unless((int) $payment->store_id === (int) $store->id, 403);
        $actor = $request->user();
        $file = $request->file('proof');
        $path = $file->store('subscription-proofs/'.$store->id, 'local');
        $updated = $this->service->submitProof($payment, 'local', $path, $actor, $request->ip(), $request->userAgent());

        return response()->json(['success' => true, 'data' => $updated]);
    }

    public function payments(Request $request)
    {
        $store = $this->store($request);

        return SubscriptionPayment::query()->where('store_id', $store->id)->with('plan')->orderByDesc('id')->paginate((int) $request->input('per_page', 20));
    }

    public function startTrial(Request $request)
    {
        $store = $this->store($request);
        $actor = $request->user();
        $subscription = $this->service->startTrial($store, $actor, $request->ip(), $request->userAgent());

        return response()->json(['success' => true, 'data' => $subscription]);
    }
}
