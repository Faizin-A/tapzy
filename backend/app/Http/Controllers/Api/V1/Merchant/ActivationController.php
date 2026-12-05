<?php

namespace App\Http\Controllers\Api\V1\Merchant;

use App\Http\Controllers\Controller;
use App\Http\Requests\Merchant\ActivateMerchantRequest;
use App\Http\Resources\AuthUserResource;
use App\Services\Merchant\MerchantNfcActivationService;
use Illuminate\Support\Facades\Auth;

class ActivationController extends Controller
{
    public function store(string $token, ActivateMerchantRequest $request, MerchantNfcActivationService $service): AuthUserResource
    {
        $data = $request->safe()->except('activation_code');
        $user = $service->activate($token, (string) $request->validated('activation_code'), $data);
        Auth::guard('web')->login($user);
        $request->session()->regenerate();
        $request->session()->put('auth_session_generation', $user->session_generation);

        return AuthUserResource::make($user);
    }
}
