<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\Subscription\RejectPaymentRequest;
use App\Models\SubscriptionPayment;
use App\Services\Subscription\SubscriptionService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

class SubscriptionPaymentController extends Controller
{
    public function __construct(private readonly SubscriptionService $service) {}

    public function index(Request $request)
    {
        $query = SubscriptionPayment::query()->with(['store', 'plan', 'submittedBy', 'verifiedBy'])->orderByDesc('id');

        if ($request->filled('status')) {
            $query->where('status', $request->string('status'));
        }

        if ($request->filled('store_id')) {
            $query->where('store_id', (int) $request->input('store_id'));
        }

        if ($request->filled('search')) {
            $search = (string) $request->input('search');
            $query->where(function ($query) use ($search): void {
                $query->where('invoice_number', 'like', '%'.$search.'%')
                    ->orWhereHas('store', fn ($store) => $store->where('name', 'like', '%'.$search.'%'));
            });
        }

        return $query->paginate((int) $request->input('per_page', 20));
    }

    public function show(SubscriptionPayment $payment)
    {
        return response()->json([
            'success' => true,
            'data' => $payment->load(['store', 'plan', 'subscription', 'submittedBy', 'verifiedBy']),
        ]);
    }

    public function approve(Request $request, SubscriptionPayment $payment)
    {
        $actor = $request->user();
        $updated = $this->service->approvePayment($payment, $actor, $request->ip(), $request->userAgent());

        return response()->json(['success' => true, 'data' => $updated]);
    }

    public function reject(RejectPaymentRequest $request, SubscriptionPayment $payment)
    {
        $actor = $request->user();
        $updated = $this->service->rejectPayment($payment, $request->validated('reason'), $actor, $request->ip(), $request->userAgent());

        return response()->json(['success' => true, 'data' => $updated]);
    }

    public function proof(SubscriptionPayment $payment): StreamedResponse
    {
        $path = $payment->proof_path;
        $disk = $payment->proof_disk ?: 'local';

        if (! is_string($path) || $path === '' || config('filesystems.disks.'.$disk) === null) {
            abort(404);
        }

        try {
            $storage = Storage::disk($disk);
            $exists = $storage->exists($path);
        } catch (\Throwable) {
            abort(404);
        }

        if (! $exists) {
            abort(404);
        }

        try {
            return $storage->response($path, null, [], 'attachment');
        } catch (\Throwable) {
            abort(404);
        }
    }
}
