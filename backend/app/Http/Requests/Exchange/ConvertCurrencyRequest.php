<?php

namespace App\Http\Requests\Exchange;

use App\Domain\Money\Currency;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class ConvertCurrencyRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'from' => ['required', 'string', Rule::in(Currency::codes())],
            'to' => ['required', 'string', Rule::in(Currency::codes())],
            'amount' => ['required', 'string', 'regex:/^\d+(\.\d{1,2})?$/', 'gt:0'],
            'date' => ['sometimes', 'date_format:Y-m-d'],
        ];
    }
}
