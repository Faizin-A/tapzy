<?php

namespace App\Http\Controllers\Api\V1\Merchant;

use App\Http\Controllers\Controller;
use App\Http\Requests\Merchant\Subscription\CreatePaymentRequest;
use App\Http\Requests\Merchant\Subscription\UploadProofRequest;
use App\Models\Store;
use App\Models\StoreSubscription;
use App\Models\SubscriptionPayment;
use App\Models\SubscriptionPlan;
use App\Services\Subscription\SubscriptionService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Throwable;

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

        $subscription = $this->service->currentSubscription($store);
        $pending = SubscriptionPayment::query()
            ->where('store_id', $store->id)
            ->whereIn('status', ['pending', 'submitted'])
            ->with('plan')
            ->first();
        $history = StoreSubscription::query()
            ->where('store_id', $store->id)
            ->with('plan')
            ->orderByDesc('id')
            ->limit(20)
            ->get();

        return response()->json([
            'success' => true,
            'data' => [
                'store' => [
                    'id' => $store->id,
                    'name' => $store->name,
                    'is_active' => $store->is_active,
                    'expires_at' => $store->expires_at?->toIso8601String(),
                ],
                'subscription' => $subscription,
                'subscription_history' => $history,
                'pending_payment' => $pending,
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

        if (! in_array($payment->status, ['pending', 'submitted'], true)) {
            throw ValidationException::withMessages(['payment' => 'Payment sudah diproses dan bukti tidak dapat diubah.']);
        }

        $actor = $request->user();
        $file = $request->file('proof');
        $disk = 'local';
        $path = $file->store('subscription-proofs/'.$store->id, $disk);

        if (! is_string($path) || $path === '') {
            throw new \RuntimeException('Gagal menyimpan file bukti pembayaran.');
        }

        try {
            $updated = $this->service->submitProof($payment, $disk, $path, $actor, $request->ip(), $request->userAgent());
        } catch (Throwable $exception) {
            try {
                Storage::disk($disk)->delete($path);
            } catch (Throwable) {
            }

            throw $exception;
        }

        return response()->json(['success' => true, 'data' => $updated]);
    }

    public function payments(Request $request)
    {
        $store = $this->store($request);

        return SubscriptionPayment::query()->where('store_id', $store->id)->with('plan')->orderByDesc('id')->paginate((int) $request->input('per_page', 20));
    }

    public function cancelPayment(Request $request, SubscriptionPayment $payment)
    {
        $store = $this->store($request);
        abort_unless((int) $payment->store_id === (int) $store->id, 403);

        $cancelled = $this->service->cancelPayment($payment, $request->user(), $request->ip(), $request->userAgent());

        return response()->json(['success' => true, 'data' => $cancelled]);
    }
}
