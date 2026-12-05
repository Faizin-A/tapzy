<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Auth\LoginRequest;
use App\Http\Resources\AuthUserResource;
use App\Models\Store;
use App\Models\User;
use App\Services\Auth\LoginAttemptLimiter;
use App\Services\Auth\LoginEligibility;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;

class AuthController extends Controller
{
    public function login(LoginRequest $request, LoginEligibility $eligibility, LoginAttemptLimiter $limiter): AuthUserResource
    {
        $validated = $request->validated();
        $identity = $this->loginIdentity($validated);
        $ip = (string) $request->ip();
        $limiter->ensureAllowed($identity, $ip);
        $user = null;

        if (isset($validated['store_code'])) {
            $store = Store::query()
                ->where('store_code', $validated['store_code'])
                ->where('is_active', true)
                ->first();

            if ($store !== null) {
                $user = User::query()
                    ->where('store_id', $store->getKey())
                    ->where('role', 'merchant')
                    ->where('username', $validated['username'])
                    ->first();
            }

            if ($user === null || ! Hash::check($validated['password'], $user->password)) {
                $this->rejectLogin($request, $limiter, $identity, $ip);
            }

            Auth::guard('web')->login($user);
        } else {
            $identityField = isset($validated['username']) ? 'username' : 'email';
            if (! Auth::guard('web')->attempt([
                $identityField => $validated[$identityField],
                'role' => 'super_admin',
                'store_id' => null,
                'password' => $validated['password'],
            ])) {
                $this->rejectLogin($request, $limiter, $identity, $ip);
            }

            $user = Auth::guard('web')->user();
        }

        if (! $user instanceof User || ! $eligibility->allows($user)) {
            $this->rejectLogin($request, $limiter, $identity, $ip);
        }

        $user = User::query()->find($user->getKey());

        if (! $eligibility->allows($user)
            || ! is_int($user->session_generation)
            || $user->session_generation < 1) {
            $this->rejectLogin($request, $limiter, $identity, $ip);
        }

        $limiter->clearIdentityAfterSuccess($identity, $ip);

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

    private function rejectLogin(LoginRequest $request, LoginAttemptLimiter $limiter, string $identity, string $ip): never
    {
        $limiter->recordFailure($identity, $ip);
        Auth::guard('web')->logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        $field = $request->filled('username') ? 'username' : 'email';
        $label = $field === 'username' ? 'Username atau password salah.' : 'Email atau password salah.';
        throw ValidationException::withMessages([$field => [$label]]);
    }

    /** @param array<string, string> $validated */
    private function loginIdentity(array $validated): string
    {
        $identity = $validated['username'] ?? $validated['email'] ?? '';

        return isset($validated['store_code'])
            ? $validated['store_code'].'|'.$identity
            : $identity;
    }
}
