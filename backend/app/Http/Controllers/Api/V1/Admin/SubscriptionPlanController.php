<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\Subscription\StorePlanRequest;
use App\Http\Requests\Admin\Subscription\UpdatePlanRequest;
use App\Models\SubscriptionPlan;
use App\Services\Subscription\SubscriptionService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class SubscriptionPlanController extends Controller
{
    public function __construct(private readonly SubscriptionService $service) {}

    public function index(Request $request)
    {
        return SubscriptionPlan::with('limits')->orderBy('sort_order')->orderBy('id')->get();
    }

    public function store(StorePlanRequest $request)
    {
        $plan = DB::transaction(function () use ($request): SubscriptionPlan {
            $plan = $this->service->createPlan(
                $request->safe()->except('limits'),
                $request->user(),
                $request->ip(),
                $request->userAgent(),
            );

            foreach ($request->validated('limits', []) as $limit) {
                $plan->limits()->create($limit);
            }

            return $plan->load('limits');
        });

        return response()->json(['success' => true, 'data' => $plan], 201);
    }

    public function update(UpdatePlanRequest $request, SubscriptionPlan $plan)
    {
        $updated = DB::transaction(function () use ($request, $plan): SubscriptionPlan {
            $updated = $this->service->updatePlan(
                $plan,
                $request->safe()->except('limits'),
                $request->user(),
                $request->ip(),
                $request->userAgent(),
            );

            if ($request->has('limits')) {
                $updated->limits()->delete();
                foreach ($request->validated('limits', []) as $limit) {
                    $updated->limits()->create($limit);
                }
            }

            return $updated->fresh('limits');
        });

        return response()->json(['success' => true, 'data' => $updated]);
    }

    public function destroy(Request $request, SubscriptionPlan $plan)
    {
        if ($plan->subscriptions()->exists() || $plan->payments()->exists()) {
            $this->service->deactivatePlan($plan, $request->user(), $request->ip(), $request->userAgent());

            return response()->json(['success' => true, 'message' => 'Paket dinonaktifkan karena sudah memiliki riwayat.']);
        }

        $plan->delete();

        return response()->noContent();
    }
}
