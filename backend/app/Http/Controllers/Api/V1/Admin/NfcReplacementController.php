<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Http\Controllers\Controller;
use App\Models\NfcCard;
use App\Services\Platform\NfcReplacementService;
use Illuminate\Http\Request;

class NfcReplacementController extends Controller
{
    public function store(Request $request, NfcCard $card, NfcReplacementService $service)
    {
        $data = $request->validate(['reason' => ['required', 'string', 'max:255']]);

        return response()->json($service->replace($card, $request->user(), $data['reason']), 201);
    }
}
