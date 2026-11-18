<?php
namespace App\Http\Requests\Merchant\Subscription;
use Illuminate\Foundation\Http\FormRequest;
class UploadProofRequest extends FormRequest {
    public function authorize(): bool { return $this->user()?->role === 'merchant'; }
    public function rules(): array {
        return [
            'proof' => ['required','file','mimes:jpg,jpeg,png,pdf','max:5120'],
        ];
    }
}
