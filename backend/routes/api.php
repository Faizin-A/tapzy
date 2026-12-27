<?php

use App\Http\Controllers\Api\V1\Admin\MerchantAccountController as AdminMerchantAccountController;
use App\Http\Controllers\Api\V1\Admin\MerchantRecoveryController;
use App\Http\Controllers\Api\V1\Admin\NfcCardController;
use App\Http\Controllers\Api\V1\Admin\NfcInventoryController;
use App\Http\Controllers\Api\V1\Admin\NfcReplacementController;
use App\Http\Controllers\Api\V1\Admin\StoreController;
use App\Http\Controllers\Api\V1\Admin\StoreExpiryWarningController;
use App\Http\Controllers\Api\V1\Admin\SubscriptionController as AdminSubscriptionController;
use App\Http\Controllers\Api\V1\Admin\SubscriptionPaymentController as AdminSubscriptionPaymentController;
use App\Http\Controllers\Api\V1\Admin\SubscriptionPlanController as AdminSubscriptionPlanController;
use App\Http\Controllers\Api\V1\AuthController;
use App\Http\Controllers\Api\V1\Merchant\ActivationController;
use App\Http\Controllers\Api\V1\Merchant\DailyReportController as MerchantDailyReportController;
use App\Http\Controllers\Api\V1\Merchant\DashboardController as MerchantDashboardController;
use App\Http\Controllers\Api\V1\Merchant\MerchantAccountController;
use App\Http\Controllers\Api\V1\Merchant\MerchantNotificationController;
use App\Http\Controllers\Api\V1\Merchant\NfcCardController as MerchantNfcCardController;
use App\Http\Controllers\Api\V1\Merchant\ProductController as MerchantProductController;
use App\Http\Controllers\Api\V1\Merchant\QueueController as MerchantQueueController;
use App\Http\Controllers\Api\V1\Merchant\QueueSessionController as MerchantQueueSessionController;
use App\Http\Controllers\Api\V1\Merchant\RecoveryController;
use App\Http\Controllers\Api\V1\Merchant\SubscriptionController as MerchantSubscriptionController;
use App\Http\Controllers\Api\V1\PublicCustomer\PublicOrderController;
use App\Http\Controllers\Api\V1\PublicCustomer\PublicQueueTrackingController;
use App\Http\Controllers\Api\V1\PublicCustomer\PublicStoreController;
use App\Http\Controllers\Api\V1\PublicNfc\NfcResolutionController;
use Illuminate\Support\Facades\Route;

Route::prefix('v1')->group(function () {
    Route::get('/health', function () {
        return response()->json([
            'success' => true,
            'message' => 'TAPZY API is running',
            'data' => [
                'application' => config('app.name', 'TAPZY'),
                'status' => 'healthy',
            ],
        ]);
    });

    Route::post('/auth/login', [AuthController::class, 'login']);
    Route::middleware(['web', 'throttle:merchant-activation'])->post('/merchant/activation/{token}', [ActivationController::class, 'store'])
        ->where('token', '[A-Za-z0-9]{40}');
    Route::middleware('throttle:merchant-recovery-complete')->post('/merchant/recovery/complete', [RecoveryController::class, 'complete']);

    // Stage 3 — untouched: NFC/QR handshake, updates last_used_at.
    Route::middleware('throttle:nfc-resolve')
        ->get('/public/nfc/{token}', [NfcResolutionController::class, 'show'])
        ->where('token', '[A-Za-z0-9]{40}');

    // Stage 4.1 — Public customer endpoints (read-only, no last_used_at update).
    Route::prefix('public/stores/{token}')
        ->where(['token' => '[A-Za-z0-9]{40}'])
        ->group(function () {
            Route::middleware('throttle:public-store')
                ->get('', [PublicStoreController::class, 'show']);

            Route::middleware('throttle:public-queue-status')
                ->get('/queue-status', [PublicStoreController::class, 'queueStatus']);

            Route::middleware('throttle:public-products')
                ->get('/products', [PublicStoreController::class, 'products']);

            // Stage 4.2 — Customer queue creation.
            Route::middleware('throttle:public-queue-create')
                ->post('/queues', [PublicStoreController::class, 'storeQueue']);
        });

    // Stage 4.3 — Customer queue tracking by access token.
    Route::middleware('throttle:public-queue-track')
        ->get('/public/queues/{token}', [PublicQueueTrackingController::class, 'show'])
        ->where('token', '[A-Za-z0-9]{40}');

    Route::middleware('throttle:public-queue-track')
        ->post('/public/queues/{token}/cancel', [PublicQueueTrackingController::class, 'cancel'])
        ->where('token', '[A-Za-z0-9]{40}');

    // Stage 4.4 — Customer order creation by queue access token.
    Route::middleware('throttle:public-order-create')
        ->post('/public/queues/{token}/orders', [PublicOrderController::class, 'store'])
        ->where('token', '[A-Za-z0-9]{40}');

    Route::middleware(['auth:sanctum', 'session.auth', 'active.user'])->group(function () {
        Route::post('/auth/logout', [AuthController::class, 'logout']);
        Route::get('/auth/me', [AuthController::class, 'me'])->middleware('dashboard.account');
    });

    Route::middleware(['dashboard.super_admin', 'tenant.platform'])
        ->prefix('admin')
        ->group(function () {
            Route::get('/stores/expiry-alerts', [StoreController::class, 'expiryAlerts']);
            Route::get('/notifications', [StoreExpiryWarningController::class, 'index']);
            Route::get('/stores', [StoreController::class, 'index']);
            Route::post('/stores', [StoreController::class, 'store']);
            Route::get('/merchants', [AdminMerchantAccountController::class, 'index']);
            Route::post('/merchants', [AdminMerchantAccountController::class, 'store']);
            Route::get('/merchants/{merchant}', [AdminMerchantAccountController::class, 'show'])->whereNumber('merchant');
            Route::patch('/merchants/{merchant}', [AdminMerchantAccountController::class, 'update'])->whereNumber('merchant');
            Route::patch('/merchants/{merchant}/status', [AdminMerchantAccountController::class, 'status'])->whereNumber('merchant');
            Route::patch('/merchants/{merchant}/primary', [AdminMerchantAccountController::class, 'primary'])->whereNumber('merchant');
            Route::post('/merchants/{merchant}/reset-password', [AdminMerchantAccountController::class, 'resetPassword'])->whereNumber('merchant');
            Route::delete('/merchants/{merchant}', [AdminMerchantAccountController::class, 'destroy'])->whereNumber('merchant');
            Route::get('/nfc-cards', [NfcCardController::class, 'index']);
            Route::post('/stores/{store}/nfc-cards', [NfcCardController::class, 'store'])->whereNumber('store');
            Route::get('/nfc-cards/{nfcCard}', [NfcCardController::class, 'show'])->whereNumber('nfcCard');
            Route::get('/nfc-cards/{nfcCard}/url', [NfcCardController::class, 'showUrl'])->whereNumber('nfcCard');
            Route::post('/nfc-cards/{nfcCard}/activation-code', [NfcCardController::class, 'reissueActivationCode'])->whereNumber('nfcCard');
            Route::get('/nfc-cards/{nfcCard}/activation-code/status', [NfcCardController::class, 'activationCodeStatus'])->whereNumber('nfcCard');
            Route::get('/nfc-cards/{nfcCard}/activation-code', [NfcCardController::class, 'revealActivationCode'])
                ->whereNumber('nfcCard')->middleware('throttle:nfc-activation-code-reveal');
            Route::get('/nfc-cards/{nfcCard}/qr', [NfcCardController::class, 'qr'])->whereNumber('nfcCard');
            Route::patch('/nfc-cards/{nfcCard}', [NfcCardController::class, 'update'])->whereNumber('nfcCard');
            Route::patch('/nfc-cards/{nfcCard}/status', [NfcCardController::class, 'updateStatus'])->whereNumber('nfcCard');
            Route::delete('/nfc-cards/{nfcCard}', [NfcCardController::class, 'destroy'])->whereNumber('nfcCard');
            Route::delete('/nfc-cards/{nfcCard}/force', [NfcCardController::class, 'forceDestroy'])->whereNumber('nfcCard');
            Route::get('/stores/{store}', [StoreController::class, 'show'])->whereNumber('store');
            Route::patch('/stores/{store}', [StoreController::class, 'update'])->whereNumber('store');
            Route::patch('/stores/{store}/status', [StoreController::class, 'updateStatus'])->whereNumber('store');
            Route::patch('/stores/{store}/expiry', [StoreController::class, 'updateExpiry'])->whereNumber('store');
            Route::delete('/stores/{store}', [StoreController::class, 'destroy'])->whereNumber('store');
            Route::delete('/stores/{store}/force', [StoreController::class, 'forceDestroy'])->whereNumber('store');
            Route::post('/stores/{store}/expiry-warning', [StoreExpiryWarningController::class, 'send'])->whereNumber('store');

            Route::get('/subscription-plans', [AdminSubscriptionPlanController::class, 'index']);
            Route::post('/subscription-plans', [AdminSubscriptionPlanController::class, 'store']);
            Route::patch('/subscription-plans/{plan}', [AdminSubscriptionPlanController::class, 'update'])->whereNumber('plan');
            Route::delete('/subscription-plans/{plan}', [AdminSubscriptionPlanController::class, 'destroy'])->whereNumber('plan');

            Route::get('/subscriptions', [AdminSubscriptionController::class, 'index']);
            Route::get('/subscriptions/{subscription}', [AdminSubscriptionController::class, 'show'])->whereNumber('subscription');
            Route::post('/stores/{store}/trial', [AdminSubscriptionController::class, 'startTrial'])->whereNumber('store');
            Route::post('/stores/{store}/subscription/activate', [AdminSubscriptionController::class, 'activate'])->whereNumber('store');
            Route::patch('/subscriptions/{subscription}/extend', [AdminSubscriptionController::class, 'extend'])->whereNumber('subscription');
            Route::patch('/subscriptions/{subscription}/suspend', [AdminSubscriptionController::class, 'suspend'])->whereNumber('subscription');
            Route::patch('/subscriptions/{subscription}/reactivate', [AdminSubscriptionController::class, 'reactivate'])->whereNumber('subscription');

            Route::get('/subscription-payments', [AdminSubscriptionPaymentController::class, 'index']);
            Route::get('/subscription-payments/{payment}', [AdminSubscriptionPaymentController::class, 'show'])->whereNumber('payment');
            Route::post('/subscription-payments/{payment}/approve', [AdminSubscriptionPaymentController::class, 'approve'])->whereNumber('payment');
            Route::post('/subscription-payments/{payment}/reject', [AdminSubscriptionPaymentController::class, 'reject'])->whereNumber('payment');
            Route::get('/subscription-payments/{payment}/proof', [AdminSubscriptionPaymentController::class, 'proof'])->whereNumber('payment');

            Route::get('/nfc-inventory', [NfcInventoryController::class, 'index']);
            Route::post('/nfc-inventory/import', [NfcInventoryController::class, 'import']);
            Route::post('/nfc-cards/{card}/replace', [NfcReplacementController::class, 'store'])->whereNumber('card');
            Route::get('/merchant-recovery-requests', [MerchantRecoveryController::class, 'index']);
            Route::get('/merchant-recovery-requests/{recovery}', [MerchantRecoveryController::class, 'show'])->whereNumber('recovery');
            Route::post('/merchants/{merchant}/recovery-token', [MerchantRecoveryController::class, 'issueForMerchant'])
                ->whereNumber('merchant')->middleware('throttle:merchant-recovery-issue');
            Route::post('/merchant-recovery-requests/{recovery}/issue', [MerchantRecoveryController::class, 'issue'])
                ->whereNumber('recovery')->middleware('throttle:merchant-recovery-issue');
            Route::post('/merchant-recovery-requests/{recovery}/approve', [MerchantRecoveryController::class, 'approve'])
                ->whereNumber('recovery')->middleware('throttle:merchant-recovery-issue');
            Route::post('/merchant-recovery-requests/{recovery}/reissue', [MerchantRecoveryController::class, 'reissue'])
                ->whereNumber('recovery')->middleware('throttle:merchant-recovery-reissue');
            Route::post('/merchant-recovery-requests/{recovery}/revoke', [MerchantRecoveryController::class, 'revoke'])
                ->whereNumber('recovery')->middleware('throttle:merchant-recovery-revoke');
            Route::post('/merchant-recovery-requests/{recovery}/reject', [MerchantRecoveryController::class, 'reject'])->whereNumber('recovery');
        });

    Route::middleware('dashboard.merchant')
        ->prefix('merchant')
        ->group(function () {
            Route::get('/dashboard', [MerchantDashboardController::class, 'dashboard']);
            Route::get('/profile', [MerchantDashboardController::class, 'profile']);
            Route::patch('/profile', [MerchantDashboardController::class, 'updateProfile']);
            Route::get('/account', [MerchantAccountController::class, 'show']);
            Route::patch('/account', [MerchantAccountController::class, 'update']);
            Route::post('/recovery-requests', [RecoveryController::class, 'request'])->middleware('throttle:merchant-recovery-request');
            Route::get('/notifications', [MerchantNotificationController::class, 'index']);
            Route::patch('/notifications/{notification}/read', [MerchantNotificationController::class, 'markRead'])->whereNumber('notification');
            Route::middleware('merchant.capability')->group(function () {
                Route::get('/reports/daily', [MerchantDailyReportController::class, 'show']);
                Route::get('/reports/daily/export', [MerchantDailyReportController::class, 'export']);
                Route::get('/reports/daily/export/xlsx', [MerchantDailyReportController::class, 'exportExcel']);
                Route::get('/queue-session', [MerchantQueueSessionController::class, 'show']);
                Route::post('/queue-session', [MerchantQueueSessionController::class, 'open']);
                Route::patch('/queue-session/close', [MerchantQueueSessionController::class, 'close']);
                Route::post('/queue-session/reset', [MerchantQueueSessionController::class, 'reset']);
                Route::get('/queues', [MerchantQueueController::class, 'index']);
                Route::post('/queues/manual', [MerchantQueueController::class, 'storeManual']);
                Route::post('/queues/next/call', [MerchantQueueController::class, 'callNext']);
                Route::get('/queues/{queue}', [MerchantQueueController::class, 'show'])->whereNumber('queue');
                Route::get('/queues/{queue}/announcement-audio', [MerchantQueueController::class, 'announcementAudio'])->whereNumber('queue');
                Route::patch('/queues/{queue}/order-payment', [MerchantQueueController::class, 'updateOrderPayment'])->whereNumber('queue');
                Route::post('/queues/{queue}/call', [MerchantQueueController::class, 'call'])->whereNumber('queue');
                Route::post('/queues/{queue}/start', [MerchantQueueController::class, 'start'])->whereNumber('queue');
                Route::post('/queues/{queue}/skip', [MerchantQueueController::class, 'skip'])->whereNumber('queue');
                Route::post('/queues/{queue}/cancel', [MerchantQueueController::class, 'cancel'])->whereNumber('queue');
                Route::post('/queues/{queue}/complete', [MerchantQueueController::class, 'complete'])->whereNumber('queue');
                Route::get('/products', [MerchantProductController::class, 'index']);
                Route::post('/products', [MerchantProductController::class, 'store']);
                Route::get('/products/{product}', [MerchantProductController::class, 'show'])->whereNumber('product');
                Route::patch('/products/{product}', [MerchantProductController::class, 'update'])->whereNumber('product');
                Route::delete('/products/{product}', [MerchantProductController::class, 'destroy'])->whereNumber('product');
                Route::patch('/products/{product}/status', [MerchantProductController::class, 'status'])->whereNumber('product');
            });

            Route::get('/subscription', [MerchantSubscriptionController::class, 'show']);
            Route::get('/subscription/plans', [MerchantSubscriptionController::class, 'plans']);
            Route::post('/subscription/payments', [MerchantSubscriptionController::class, 'createPayment']);
            Route::post('/subscription/payments/{payment}/proof', [MerchantSubscriptionController::class, 'uploadProof'])->whereNumber('payment');
            Route::post('/subscription/payments/{payment}/cancel', [MerchantSubscriptionController::class, 'cancelPayment'])->whereNumber('payment');
            Route::get('/subscription/payments', [MerchantSubscriptionController::class, 'payments']);
            Route::get('/nfc-cards', [MerchantNfcCardController::class, 'index']);
            Route::get('/nfc-cards/{nfcCard}', [MerchantNfcCardController::class, 'show'])->whereNumber('nfcCard');
            Route::get('/nfc-cards/{nfcCard}/qr', [MerchantNfcCardController::class, 'qr'])->whereNumber('nfcCard');
        });
});

Route::get('/user', [AuthController::class, 'me'])
    ->middleware(['auth:sanctum', 'session.auth', 'active.user', 'dashboard.account']);
