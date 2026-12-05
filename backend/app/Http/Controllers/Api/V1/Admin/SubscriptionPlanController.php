<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\Subscription\StorePlanRequest;
use App\Http\Requests\Admin\Subscription\UpdatePlanRequest;
use App\Models\SubscriptionPlan;
use Illuminate\Http\Request;

class SubscriptionPlanController extends Controller
{
    public function index(Request $request)
    {
        return SubscriptionPlan::with('limits')->orderBy('sort_order')->orderBy('id')->get();
    }

    public function store(StorePlanRequest $request)
    {
        $plan = SubscriptionPlan::create($request->safe()->except('limits'));
        foreach ($request->validated('limits', []) as $limit) {
            $plan->limits()->create($limit);
        }

        return response()->json(['success' => true, 'data' => $plan->load('limits')], 201);
    }

    public function update(UpdatePlanRequest $request, SubscriptionPlan $plan)
    {
        $plan = $this->service->updatePlan($plan, $request->safe()->except('limits'), $request->user(), $request->ip(), $request->userAgent());
        if ($request->has('limits')) {
            $plan->limits()->delete();
            foreach ($request->validated('limits', []) as $limit) {
                $plan->limits()->create($limit);
            }
        }

        return response()->json(['success' => true, 'data' => $plan->fresh('limits')]);
    }

    public function destroy(SubscriptionPlan $plan)
    {
        if ($plan->subscriptions()->exists() || $plan->payments()->exists()) {
            $plan->is_active = false;
            $plan->save();

            return response()->json(['success' => true, 'message' => 'Paket dinonaktifkan karena sudah memiliki riwayat.']);
        }

        $plan->delete();

        return response()->noContent();
    }
}
