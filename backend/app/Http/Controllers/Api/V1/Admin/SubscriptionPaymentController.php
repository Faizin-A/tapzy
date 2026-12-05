<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\Subscription\RejectPaymentRequest;
use App\Models\SubscriptionPayment;
use App\Services\Subscription\SubscriptionService;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class SubscriptionPaymentController extends Controller
{
    public function __construct(private readonly SubscriptionService $service) {}

    public function index(Request $request)
    {
        $query = SubscriptionPayment::query()->with(['store', 'plan', 'submittedBy', 'verifiedBy'])->orderByDesc('id');
        if ($request->filled('status')) {
            $query->where('status', $request->string('status'));
        }

        return $query->paginate((int) $request->input('per_page', 20));
    }

    public function show(SubscriptionPayment $payment)
    {
        return $payment->load(['store', 'plan', 'subscription', 'submittedBy', 'verifiedBy']);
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

    public function proof(SubscriptionPayment $payment): BinaryFileResponse
    {
        abort_unless($payment->proof_path !== null, 404);
        $disk = $payment->proof_disk ?: 'local';
        $path = storage_path('app/'.$payment->proof_path);
        abort_unless(is_file($path), 404);

        return response()->file($path, ['Content-Type' => mime_content_type($path) ?: 'application/octet-stream']);
    }
}
