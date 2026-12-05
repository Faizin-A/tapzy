<?php

namespace App\Services\Auth;

use Illuminate\Support\Facades\RateLimiter;

class LoginAttemptLimiter
{
    private const DECAY_SECONDS = 900;

    /** @return array{identity: string, identity_ip: string, ip: string} */
    public function keysFor(string $identity, string $ip): array
    {
        $normalizedIdentity = mb_strtolower(trim(mb_substr($identity, 0, 300)));
        $key = (string) config('app.key');
        $identityHash = hash_hmac('sha256', $normalizedIdentity, $key);
        $ipHash = hash_hmac('sha256', $ip, $key);

        return [
            'identity' => 'auth-login:identity:'.$identityHash,
            'identity_ip' => 'auth-login:identity-ip:'.$identityHash.':'.$ipHash,
            'ip' => 'auth-login:ip:'.$ipHash,
        ];
    }

    public function ensureAllowed(string $identity, string $ip): void
    {
        $keys = $this->keysFor($identity, $ip);

        if (RateLimiter::tooManyAttempts($keys['identity'], 10)
            || RateLimiter::tooManyAttempts($keys['identity_ip'], 5)
            || RateLimiter::tooManyAttempts($keys['ip'], 30)) {
            abort(429);
        }
    }

    public function recordFailure(string $identity, string $ip): void
    {
        foreach ($this->keysFor($identity, $ip) as $key) {
            RateLimiter::hit($key, self::DECAY_SECONDS);
        }
    }

    public function clearIdentityAfterSuccess(string $identity, string $ip): void
    {
        $keys = $this->keysFor($identity, $ip);
        RateLimiter::clear($keys['identity']);
        RateLimiter::clear($keys['identity_ip']);
    }
}
