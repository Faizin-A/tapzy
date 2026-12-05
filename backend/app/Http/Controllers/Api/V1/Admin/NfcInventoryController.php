<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Http\Controllers\Controller;
use App\Models\NfcCardInventory;
use App\Services\Platform\NfcInventoryService;
use Illuminate\Http\Request;

class NfcInventoryController extends Controller
{
    public function index()
    {
        return NfcCardInventory::query()->latest()->paginate(50);
    }

    public function import(Request $request, NfcInventoryService $service)
    {
        $data = $request->validate(['items' => ['required', 'array', 'min:1'], 'items.*.uid' => ['required', 'string', 'max:255'], 'items.*.raw_uid' => ['nullable', 'string', 'max:255'], 'items.*.technology' => ['nullable', 'string', 'max:64'], 'items.*.card_type' => ['nullable', 'string', 'max:64'], 'items.*.notes' => ['nullable', 'string']]);

        return response()->json(['imported' => $service->import($data['items'], $request->user())], 201);
    }
}
