<?php

namespace App\Http\Controllers\Api\V1\Merchant;

use App\Http\Controllers\Controller;
use App\Http\Resources\MerchantNotificationResource;
use App\Models\MerchantNotification;
use App\Models\User;
use App\Services\Notification\StoreExpiryWarningService;
use Illuminate\Http\Request;

class MerchantNotificationController extends Controller
{
    public function index(Request $request)
    {
        $user = $this->actor($request);
        $notifications = MerchantNotification::query()->with('store')->where('recipient_user_id', $user->id)
            ->orderByDesc('sent_at')->paginate(20);

        return MerchantNotificationResource::collection($notifications)->additional([
            'unread_count' => MerchantNotification::query()->where('recipient_user_id', $user->id)->whereNull('read_at')->count(),
        ]);
    }

    public function markRead(Request $request, int $notification, StoreExpiryWarningService $service)
    {
        $user = $this->actor($request);
        $target = MerchantNotification::query()->where('recipient_user_id', $user->id)->findOrFail($notification);

        return MerchantNotificationResource::make($service->markRead($target, $user));
    }

    private function actor(Request $request): User
    {
        $user = $request->user();
        abort_unless($user instanceof User && $user->role === 'merchant', 403);

        return $user;
    }
}
