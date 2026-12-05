<?php

namespace App\Http\Controllers\Api\V1\Merchant;

use App\Http\Controllers\Controller;
use App\Services\Platform\MerchantRecoveryService;
use Illuminate\Http\Request;

class RecoveryController extends Controller
{
    public function request(Request $request, MerchantRecoveryService $service)
    {
        $result = $service->createRequest($request->user(), $request->ip(), $request->userAgent());

        return response()->json(['success' => true, 'request' => $result['request'], 'delivery' => 'external_operational_channel_required'], 202);
    }

    public function complete(Request $request, MerchantRecoveryService $service)
    {
        $data = $request->validate(['token' => ['required', 'string', 'size:64', 'alpha_num'], 'password' => ['required', 'string', 'min:12', 'confirmed']]);
        $user = $service->complete($data['token'], $data['password'], $request->ip(), $request->userAgent());

        return response()->json(['success' => true, 'user' => $user]);
    }
}
