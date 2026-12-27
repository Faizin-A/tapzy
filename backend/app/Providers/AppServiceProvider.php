<?php

namespace App\Providers;

use App\Models\AuditLog;
use App\Models\MerchantRecoveryRequest;
use App\Models\NfcCard;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Product;
use App\Models\Queue;
use App\Models\QueueSession;
use App\Models\QueueStatusHistory;
use App\Models\Store;
use App\Policies\AuditLogPolicy;
use App\Policies\OrderItemPolicy;
use App\Policies\QueueStatusHistoryPolicy;
use App\Policies\StorePolicy;
use App\Policies\TenantResourcePolicy;
use App\Support\TenantContext;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        $this->app->scoped(TenantContext::class, fn () => new TenantContext);
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        if (str_starts_with((string) config('app.url'), 'https://')) {
            URL::forceScheme('https');
        }
        RateLimiter::for('merchant-activation', function (Request $request): array {
            $token = $request->route('token');
            $tokenHash = is_string($token) ? hash('sha256', $token) : '';
            $code = $request->input('activation_code');
            $codeHash = is_string($code) ? hash('sha256', strtoupper(trim($code))) : '';

            return [
                Limit::perMinute(5)->by('merchant-activation:'.$tokenHash.':'.$request->ip()),
                Limit::perMinute(5)->by('merchant-activation-code:'.$codeHash.':'.$request->ip()),
                Limit::perHour(20)->by('merchant-activation-ip:'.$request->ip()),
            ];
        });

        RateLimiter::for('nfc-activation-code-reveal', function (Request $request): array {
            return [Limit::perMinute(10)->by('nfc-activation-code-reveal:'.($request->user()?->id ?? $request->ip()))];
        });

        RateLimiter::for('merchant-recovery-request', function (Request $request): array {
            return [Limit::perHour(3)->by('merchant-recovery-request:'.($request->user()?->id ?? $request->ip()))];
        });

        RateLimiter::for('merchant-recovery-complete', function (Request $request): array {
            $token = $request->input('token');
            $tokenIdentifier = is_string($token) && $token !== ''
                ? hash_hmac('sha256', $token, (string) config('services.tapzy.recovery_pepper'))
                : '';

            return [
                Limit::perMinute(5)->by('merchant-recovery-complete-ip:'.(string) $request->ip()),
                Limit::perMinute(5)->by('merchant-recovery-complete-token:'.$tokenIdentifier),
            ];
        });

        RateLimiter::for('merchant-recovery-issue', function (Request $request): array {
            return [
                Limit::perHour(10)->by('merchant-recovery-issue-admin:'.($request->user()?->id ?? $request->ip())),
                Limit::perHour(5)->by('merchant-recovery-issue-target:'.$this->merchantRecoveryTargetKey($request)),
            ];
        });

        RateLimiter::for('merchant-recovery-reissue', function (Request $request): array {
            return [
                Limit::perHour(10)->by('merchant-recovery-reissue-admin:'.($request->user()?->id ?? $request->ip())),
                Limit::perHour(5)->by('merchant-recovery-reissue-target:'.$this->merchantRecoveryTargetKey($request)),
            ];
        });

        RateLimiter::for('merchant-recovery-revoke', function (Request $request): array {
            return [
                Limit::perHour(20)->by('merchant-recovery-revoke-admin:'.($request->user()?->id ?? $request->ip())),
            ];
        });

        RateLimiter::for('nfc-resolve', function (Request $request): array {
            $token = $request->route('token');
            $tokenHash = is_string($token) ? hash('sha256', $token) : '';
            $ip = (string) $request->ip();

            return [
                Limit::perMinute(60)->by('nfc-resolve-ip:'.$ip),
                Limit::perMinute(30)->by('nfc-resolve-token:'.$tokenHash),
            ];
        });

        // Stage 4.1 — Public store profile (opened once per NFC/QR tap).
        RateLimiter::for('public-store', function (Request $request): array {
            $token = $request->route('token');
            $tokenHash = is_string($token) ? hash('sha256', $token) : '';
            $ip = (string) $request->ip();

            return [
                Limit::perMinute(60)->by('pstore-token:'.$tokenHash.':'.$ip),
                Limit::perMinute(300)->by('pstore-ip:'.$ip),
            ];
        });

        // Stage 4.1 — Public queue-status polling (called every 5-10 seconds).
        // Per-IP-token limit allows one device to poll comfortably at a 5-second
        // interval (12 req/min) with burst headroom. The per-IP cumulative limit
        // protects against flooding through shared public WiFi/NAT while still
        // supporting ~25 simultaneous devices per venue.
        RateLimiter::for('public-queue-status', function (Request $request): array {
            $token = $request->route('token');
            $tokenHash = is_string($token) ? hash('sha256', $token) : '';
            $ip = (string) $request->ip();

            return [
                Limit::perMinute(60)->by('pqs-token:'.$tokenHash.':'.$ip),
                Limit::perMinute(300)->by('pqs-ip:'.$ip),
            ];
        });

        // Stage 4.1 — Public product catalog (triggered on menu open and category filter).
        RateLimiter::for('public-products', function (Request $request): array {
            $token = $request->route('token');
            $tokenHash = is_string($token) ? hash('sha256', $token) : '';
            $ip = (string) $request->ip();

            return [
                Limit::perMinute(30)->by('prod-token:'.$tokenHash.':'.$ip),
                Limit::perMinute(150)->by('prod-ip:'.$ip),
            ];
        });

        // Stage 4.2 — Customer queue creation (state-mutating ticket issuance).
        RateLimiter::for('public-queue-create', function (Request $request): array {
            $token = $request->route('token');
            $tokenHash = is_string($token) ? hash('sha256', $token) : '';
            $ip = (string) $request->ip();

            return [
                Limit::perMinute(5)->by('pqc-token:'.$tokenHash.':'.$ip),
                Limit::perMinute(20)->by('pqc-ip:'.$ip),
            ];
        });

        // Stage 4.3 — Customer queue tracking by access token (read-only polling).
        // The per-token limit supports 5–10 second polling on a single device;
        // the cumulative per-IP limit protects shared public WiFi/NAT.
        RateLimiter::for('public-queue-track', function (Request $request): array {
            $token = $request->route('token');
            $tokenHash = is_string($token) ? hash('sha256', $token) : '';
            $ip = (string) $request->ip();

            return [
                Limit::perMinute(60)->by('pqt-token:'.$tokenHash.':'.$ip),
                Limit::perMinute(300)->by('pqt-ip:'.$ip),
            ];
        });

        // Stage 4.4 — Customer order creation (state-mutating, one order per queue).
        RateLimiter::for('public-order-create', function (Request $request): array {
            $token = $request->route('token');
            $tokenHash = is_string($token) ? hash('sha256', $token) : '';
            $ip = (string) $request->ip();

            return [
                Limit::perMinute(5)->by('poc-token:'.$tokenHash.':'.$ip),
                Limit::perMinute(20)->by('poc-ip:'.$ip),
            ];
        });

        foreach ([
            NfcCard::class,
            Order::class,
            Product::class,
            Queue::class,
            QueueSession::class,
        ] as $model) {
            Gate::policy($model, TenantResourcePolicy::class);
        }

        Gate::policy(Store::class, StorePolicy::class);
        Gate::policy(AuditLog::class, AuditLogPolicy::class);
        Gate::policy(OrderItem::class, OrderItemPolicy::class);
        Gate::policy(QueueStatusHistory::class, QueueStatusHistoryPolicy::class);
    }

    private function merchantRecoveryTargetKey(Request $request): string
    {
        $merchant = $request->route('merchant');
        if (is_object($merchant) && isset($merchant->id) && is_numeric($merchant->id)) {
            return (string) $merchant->id;
        }
        if (is_int($merchant) || (is_string($merchant) && ctype_digit($merchant))) {
            return (string) $merchant;
        }

        $recovery = $request->route('recovery');
        if (is_object($recovery) && isset($recovery->user_id) && is_numeric($recovery->user_id)) {
            return (string) $recovery->user_id;
        }
        if (is_int($recovery) || (is_string($recovery) && ctype_digit($recovery))) {
            $userId = MerchantRecoveryRequest::query()->whereKey((int) $recovery)->value('user_id');
            if ($userId !== null && is_numeric($userId)) {
                return (string) $userId;
            }
        }

        return 'unresolved';
    }
}
