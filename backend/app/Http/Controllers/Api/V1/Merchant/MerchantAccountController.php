<?php

namespace App\Http\Controllers\Api\V1\Merchant;

use App\Http\Controllers\Controller;
use App\Http\Requests\Merchant\UpdateMerchantAccountRequest;
use App\Models\User;
use App\Services\Audit\AuditLogService;
use App\Services\Auth\UserSessionRevocationService;
use Illuminate\Http\Request;

class MerchantAccountController extends Controller
{
    public function show(Request $request)
    {
        return response()->json(['success' => true, 'data' => $this->safeUser($this->actor($request))]);
    }

    public function update(UpdateMerchantAccountRequest $request, UserSessionRevocationService $sessions, AuditLogService $audit)
    {
        $user = $this->actor($request);
        $before = $audit->merchantSnapshot($user);
        $data = $request->validated();
        $credentialChanged = false;
        foreach (['name', 'username', 'email'] as $key) {
            if (array_key_exists($key, $data) && $data[$key] !== $user->{$key}) {
                $user->{$key} = $data[$key];
                $credentialChanged = $credentialChanged || in_array($key, ['username', 'email'], true);
            }
        }
        if (isset($data['password'])) {
            $user->password = $data['password'];
            $credentialChanged = true;
        }
        $user->save();

        if ($credentialChanged) {
            $sessions->rotateCredentials($user, $request->session()->getId());
            $request->session()->regenerate();
            $request->session()->put('auth_session_generation', $user->session_generation);
        }

        $audit->recordMerchant(AuditLogService::MERCHANT_UPDATED, $user, $user, $before, $audit->merchantSnapshot($user), $request->ip(), $request->userAgent());

        return response()->json(['success' => true, 'data' => $this->safeUser($user)]);
    }

    private function safeUser(User $user): array
    {
        return [
            'id' => $user->id,
            'name' => $user->name,
            'username' => $user->username,
            'email' => $user->email,
            'role' => $user->role,
        ];
    }

    private function actor(Request $request): User
    {
        $user = $request->user();
        abort_unless($user instanceof User && $user->role === 'merchant', 403);

        return $user;
    }
}
