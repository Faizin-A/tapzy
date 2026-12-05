<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\Merchant\ResetMerchantPasswordRequest;
use App\Http\Requests\Admin\Merchant\StoreMerchantRequest;
use App\Http\Requests\Admin\Merchant\UpdateMerchantRequest;
use App\Http\Resources\MerchantAccountResource;
use App\Models\User;
use App\Services\Admin\MerchantAccountService;
use Illuminate\Http\Request;

class MerchantAccountController extends Controller
{
    public function __construct(private readonly MerchantAccountService $service) {}

    public function index(Request $request)
    {
        $validated = $request->validate([
            'search' => ['sometimes', 'nullable', 'string', 'max:150'],
            'store_id' => ['sometimes', 'nullable', 'integer'],
            'status' => ['sometimes', 'nullable', 'in:active,archived,all'],
            'per_page' => ['sometimes', 'integer', 'min:1', 'max:100'],
        ]);
        $query = User::withTrashed()->with('store')->where('role', 'merchant');
        if (($validated['store_id'] ?? null) !== null) {
            $query->where('store_id', $validated['store_id']);
        }
        if (($validated['status'] ?? 'active') === 'active') {
            $query->whereNull('deleted_at');
        }
        if (($validated['status'] ?? 'active') === 'archived') {
            $query->whereNotNull('deleted_at');
        }
        if (($validated['search'] ?? '') !== '') {
            $term = $validated['search'];
            $query->where(fn ($q) => $q->where('name', 'like', "%{$term}%")
                ->orWhere('username', 'like', "%{$term}%")->orWhere('email', 'like', "%{$term}%"));
        }

        return MerchantAccountResource::collection($query->orderBy('store_id')->orderByDesc('is_primary')->orderBy('id')
            ->paginate($validated['per_page'] ?? 20)->withQueryString());
    }

    public function store(StoreMerchantRequest $request)
    {
        $merchant = $this->service->create($request->validated(), $this->actor($request), $request->ip(), $request->userAgent());

        return MerchantAccountResource::make($merchant)->response()->setStatusCode(201);
    }

    public function show(Request $request, int $merchant)
    {
        $target = User::withTrashed()->with('store')->where('role', 'merchant')->findOrFail($merchant);
        $this->actor($request);

        return MerchantAccountResource::make($target);
    }

    public function update(UpdateMerchantRequest $request, int $merchant)
    {
        $target = User::withTrashed()->where('role', 'merchant')->findOrFail($merchant);
        $actor = $this->actor($request);

        return MerchantAccountResource::make($this->service->update($target, $request->validated(), $actor, $request->ip(), $request->userAgent()));
    }

    public function status(Request $request, int $merchant)
    {
        $validated = $request->validate(['is_active' => ['required', 'boolean']]);
        $target = User::withTrashed()->where('role', 'merchant')->findOrFail($merchant);
        $actor = $this->actor($request);

        return MerchantAccountResource::make($this->service->setActive($target, (bool) $validated['is_active'], $actor, $request->ip(), $request->userAgent()));
    }

    public function primary(Request $request, int $merchant)
    {
        $target = User::query()->where('role', 'merchant')->findOrFail($merchant);
        $actor = $this->actor($request);

        return MerchantAccountResource::make($this->service->promotePrimary($target, $actor, $request->ip(), $request->userAgent()));
    }

    public function resetPassword(ResetMerchantPasswordRequest $request, int $merchant)
    {
        $target = User::query()->where('role', 'merchant')->findOrFail($merchant);
        $actor = $this->actor($request);
        $this->service->resetPassword($target, $request->validated('password'), $actor, $request->ip(), $request->userAgent());

        return response()->json(['success' => true, 'message' => 'Password merchant berhasil direset. Semua sesi merchant lama telah dicabut.']);
    }

    public function destroy(Request $request, int $merchant)
    {
        $target = User::withTrashed()->where('role', 'merchant')->findOrFail($merchant);
        $actor = $this->actor($request);
        $this->service->permanentlyDeleteIfUnreferenced($target, $actor, $request->ip(), $request->userAgent());

        return response()->noContent();
    }

    private function actor(Request $request): User
    {
        $user = $request->user();
        abort_unless($user instanceof User && $user->role === 'super_admin', 403);

        return $user;
    }
}
