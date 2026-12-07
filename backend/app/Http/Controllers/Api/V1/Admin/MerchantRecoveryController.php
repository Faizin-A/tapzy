<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\Merchant\AdminMerchantRecoveryActionRequest;
use App\Http\Requests\Admin\Merchant\RejectMerchantRecoveryRequest;
use App\Http\Resources\MerchantRecoveryRequestResource;
use App\Models\MerchantRecoveryRequest;
use App\Models\User;
use App\Services\Platform\MerchantRecoveryService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class MerchantRecoveryController extends Controller
{
    public function index()
    {
        return MerchantRecoveryRequestResource::collection(
            MerchantRecoveryRequest::query()->with('user')->latest()->paginate(25),
        );
    }

    public function show(MerchantRecoveryRequest $recovery)
    {
        return MerchantRecoveryRequestResource::make($recovery->load('user'));
    }

    public function issueForMerchant(
        AdminMerchantRecoveryActionRequest $request,
        int $merchant,
        MerchantRecoveryService $service,
    ): JsonResponse {
        $result = $service->issueForMerchant(
            $merchant,
            $this->actor($request),
            $request->validated('delivery_method', 'manual'),
            $request->validated('note'),
            $request->ip(),
            $request->userAgent(),
        );

        return $this->tokenResponse($request, $result, 201);
    }

    public function issue(
        AdminMerchantRecoveryActionRequest $request,
        MerchantRecoveryRequest $recovery,
        MerchantRecoveryService $service,
    ): JsonResponse {
        $result = $service->issueForRequest(
            $recovery,
            $this->actor($request),
            $request->validated('delivery_method', 'manual'),
            $request->validated('note'),
            $request->ip(),
            $request->userAgent(),
        );

        return $this->tokenResponse($request, $result, 201);
    }

    public function approve(
        AdminMerchantRecoveryActionRequest $request,
        MerchantRecoveryRequest $recovery,
        MerchantRecoveryService $service,
    ): JsonResponse {
        return $this->issue($request, $recovery, $service);
    }

    public function reissue(
        AdminMerchantRecoveryActionRequest $request,
        MerchantRecoveryRequest $recovery,
        MerchantRecoveryService $service,
    ): JsonResponse {
        $result = $service->reissue(
            $recovery,
            $this->actor($request),
            $request->validated('delivery_method', 'manual'),
            $request->validated('note'),
            $request->ip(),
            $request->userAgent(),
        );

        return $this->tokenResponse($request, $result, 200);
    }

    public function revoke(
        AdminMerchantRecoveryActionRequest $request,
        MerchantRecoveryRequest $recovery,
        MerchantRecoveryService $service,
    ) {
        $service->revoke(
            $recovery,
            $this->actor($request),
            $request->validated('note'),
            $request->ip(),
            $request->userAgent(),
        );

        return response()->noContent();
    }

    public function reject(
        RejectMerchantRecoveryRequest $request,
        MerchantRecoveryRequest $recovery,
        MerchantRecoveryService $service,
    ) {
        return MerchantRecoveryRequestResource::make(
            $service->reject(
                $recovery,
                $request->validated('reason'),
                $this->actor($request),
                $request->ip(),
                $request->userAgent(),
            ),
        );
    }

    /**
     * @param  array{recovery: MerchantRecoveryRequest, token: string, delivery_method: string}  $result
     */
    private function tokenResponse(Request $request, array $result, int $status): JsonResponse
    {
        $recovery = $result['recovery']->loadMissing('user');
        $expiresAt = $recovery->expires_at;

        return response()->json([
            'success' => true,
            'token' => $result['token'],
            'token_type' => 'merchant_recovery',
            'expires_at' => $expiresAt?->utc()->toIso8601String(),
            'expires_in_seconds' => $expiresAt === null ? 0 : max(0, (int) now()->diffInSeconds($expiresAt, false)),
            'delivery_method' => $result['delivery_method'],
            'recovery' => MerchantRecoveryRequestResource::make($recovery)->resolve($request),
        ], $status)
            ->header('Cache-Control', 'no-store')
            ->header('Pragma', 'no-cache');
    }

    private function actor(Request $request): User
    {
        $user = $request->user();
        abort_unless($user instanceof User && $user->role === 'super_admin' && $user->store_id === null, 403);

        return $user;
    }
}
