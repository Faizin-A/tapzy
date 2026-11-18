<?php

namespace App\Http\Requests\Merchant\Report;

use Illuminate\Foundation\Http\FormRequest;

class DailyReportRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->role === 'merchant';
    }

    public function rules(): array
    {
        return [
            'date' => ['sometimes', 'date_format:Y-m-d', 'before_or_equal:today', 'required_without_all:start_date,end_date'],
            'start_date' => ['sometimes', 'date_format:Y-m-d', 'required_with:end_date', 'before_or_equal:today'],
            'end_date' => ['sometimes', 'date_format:Y-m-d', 'required_with:start_date', 'after_or_equal:start_date', 'before_or_equal:today'],
            'store_id' => ['prohibited'],
            'delimiter' => ['sometimes', 'in:comma,semicolon'],
        ];
    }

    public function reportPeriod(): array
    {
        $validated = $this->validated();

        if (isset($validated['start_date'], $validated['end_date'])) {
            return [(string) $validated['start_date'], (string) $validated['end_date']];
        }

        $date = (string) ($validated['date'] ?? now()->toDateString());

        return [$date, $date];
    }

    public function reportDelimiter(): string
    {
        return $this->validated('delimiter') === 'comma' ? ',' : ';';
    }
}
