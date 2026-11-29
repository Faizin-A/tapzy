<?php

namespace App\Http\Requests\Admin\NfcCard;

use Illuminate\Validation\Rule;

class AssignNfcCardStoreRequest extends AdminNfcCardRequest
{
    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return [
            'store_id' => ['required', 'integer', 'exists:stores,id'],
        ];
    }
}