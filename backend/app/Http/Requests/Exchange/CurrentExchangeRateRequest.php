<?php

namespace App\Http\Requests\Exchange;

use App\Domain\Money\Currency;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class CurrentExchangeRateRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'currency' => ['required', 'string', Rule::in(Currency::codes())],
            'date' => ['sometimes', 'date_format:Y-m-d'],
        ];
    }
}
