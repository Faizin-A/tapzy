<?php

namespace App\Exceptions;

use Exception;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class SubscriptionExpiredException extends Exception
{
    public function render(Request $request): JsonResponse
    {
        return response()->json([
            'success' => false,
            'message' => 'Subscription toko tidak aktif. Operasional diblokir sampai subscription diperpanjang.',
            'error_code' => 'SUBSCRIPTION_EXPIRED',
        ], 403);
    }
}
