<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Auth\LoginRequest;
use App\Http\Resources\AuthUserResource;
use App\Models\User;
use App\Services\Auth\LoginEligibility;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;

class AuthController extends Controller
{
    public function login(LoginRequest $request, LoginEligibility $eligibility): AuthUserResource
    {
        $validated = $request->validated();
        $identityField = isset($validated['username']) ? 'username' : 'email';
        if (! Auth::guard('web')->attempt([
            $identityField => $validated[$identityField],
            'password' => $validated['password'],
        ])) {
            $this->rejectLogin($request);
        }

        $user = Auth::guard('web')->user();

        if (! $user instanceof User || ! $eligibility->allows($user)) {
            $this->rejectLogin($request);
        }

        $user = User::query()->find($user->getKey());

        if (! $eligibility->allows($user)
            || ! is_int($user->session_generation)
            || $user->session_generation < 1) {
            $this->rejectLogin($request);
        }

        $request->session()->regenerate();
        $request->session()->put('auth_session_generation', $user->session_generation);

        return AuthUserResource::make($user);
    }

    public function logout(Request $request): Response
    {
        Auth::guard('web')->logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();
        Auth::forgetGuards();

        return response()->noContent();
    }

    public function me(Request $request): AuthUserResource
    {
        return AuthUserResource::make($request->user());
    }

    private function rejectLogin(LoginRequest $request): never
    {
        Auth::guard('web')->logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        $field = $request->filled('username') ? 'username' : 'email';
        $label = $field === 'username' ? 'Username atau password salah.' : 'Email atau password salah.';
        throw ValidationException::withMessages([$field => [$label]]);
    }
}
