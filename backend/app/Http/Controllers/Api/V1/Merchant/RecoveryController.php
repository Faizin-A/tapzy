<?php

namespace App\Http\Controllers\Api\V1\Merchant;

use App\Http\Controllers\Controller;
use App\Http\Requests\Merchant\CompleteMerchantRecoveryRequest;
use App\Http\Resources\MerchantRecoveryRequestResource;
use App\Services\Platform\MerchantRecoveryService;
use Illuminate\Http\Request;

class RecoveryController extends Controller
{
    public function request(Request $request, MerchantRecoveryService $service)
    {
        $recovery = $service->createRequest($request->user(), $request->ip(), $request->userAgent());

        return response()->json([
            'success' => true,
            'message' => 'Permintaan recovery dicatat. Super Admin akan menerbitkan token setelah verifikasi identitas.',
            'request' => MerchantRecoveryRequestResource::make($recovery),
        ], 202);
    }

    public function complete(CompleteMerchantRecoveryRequest $request, MerchantRecoveryService $service)
    {
        $service->complete(
            $request->validated('token'),
            $request->validated('password'),
            $request->ip(),
            $request->userAgent(),
        );

        return response()->json([
            'success' => true,
            'message' => 'Password berhasil diubah. Silakan login kembali dengan password baru.',
        ]);
    }
}
