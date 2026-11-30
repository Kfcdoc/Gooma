<?php

namespace App\Http\Requests\Finance;

use App\Domain\Money\Currency;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreAdvanceRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'concept' => ['required', 'string', 'max:150'],
            'reference' => ['sometimes', 'nullable', 'string', 'max:80'],
            'amount' => ['required', 'string', 'regex:/^\d+(\.\d{1,2})?$/', 'gt:0'],
            'currency' => ['required', 'string', Rule::in(Currency::codes())],
            'movement_date' => ['required', 'date_format:Y-m-d'],
            'notes' => ['sometimes', 'nullable', 'string', 'max:500'],
        ];
    }
}
