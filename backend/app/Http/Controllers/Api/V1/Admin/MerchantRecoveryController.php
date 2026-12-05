<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Http\Controllers\Controller;
use App\Models\MerchantRecoveryRequest;
use App\Services\Platform\MerchantRecoveryService;
use Illuminate\Http\Request;

class MerchantRecoveryController extends Controller
{
    public function index()
    {
        return MerchantRecoveryRequest::query()->with('user')->latest()->paginate(25);
    }

    public function show(MerchantRecoveryRequest $recovery)
    {
        return $recovery->load('user');
    }

    public function approve(Request $request, MerchantRecoveryRequest $recovery, MerchantRecoveryService $service)
    {
        return $service->approve($recovery, $request->user(), $request->ip(), $request->userAgent());
    }

    public function reject(Request $request, MerchantRecoveryRequest $recovery, MerchantRecoveryService $service)
    {
        $data = $request->validate(['reason' => ['required', 'string', 'max:1000']]);

        return $service->reject($recovery, $data['reason'], $request->user(), $request->ip(), $request->userAgent());
    }
}
