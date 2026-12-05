<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Http\Controllers\Controller;
use App\Http\Resources\MerchantNotificationResource;
use App\Models\MerchantNotification;
use App\Models\Store;
use App\Models\User;
use App\Services\Notification\StoreExpiryWarningService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

class StoreExpiryWarningController extends Controller
{
    public function index(Request $request)
    {
        $validated = $request->validate([
            'store_id' => ['sometimes', 'integer'],
            'per_page' => ['sometimes', 'integer', 'min:1', 'max:100'],
        ]);
        $query = MerchantNotification::query()->with(['store', 'recipient', 'sender'])->where('type', 'store_expiry_warning');
        if (isset($validated['store_id'])) {
            $query->where('store_id', $validated['store_id']);
        }

        return MerchantNotificationResource::collection($query->orderByDesc('sent_at')->paginate($validated['per_page'] ?? 20));
    }

    public function send(Request $request, Store $store, StoreExpiryWarningService $service)
    {
        $actor = $request->user();
        abort_unless($actor instanceof User, 403);
        Gate::forUser($actor)->authorize('manage', $store);
        $result = $service->send($store, $actor);

        return response()->json([
            'success' => true,
            'created' => $result['created'],
            'message' => $result['created'] ? 'Peringatan tersimpan dan dikirim ke primary merchant.' : 'Peringatan untuk masa berlaku ini sudah pernah dikirim.',
            'data' => (new MerchantNotificationResource($result['notification']))->resolve(),
        ], $result['created'] ? 201 : 200);
    }
}
