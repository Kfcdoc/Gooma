<?php

namespace App\Http\Requests\Finance;

use App\Domain\Costs\BudgetCalculator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateProjectExtrasRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'base_cost' => ['sometimes', 'required', 'string', 'regex:/^\d+(\.\d{1,2})?$/'],
            'extras' => ['required', 'array', 'min:1'],
            'extras.*.code' => ['required', 'string', 'max:40'],
            'extras.*.name' => ['required', 'string', 'max:120'],
            'extras.*.percent' => ['required', 'integer', 'min:0', 'max:100'],
            'extras.*.type' => [
                'required',
                Rule::in([BudgetCalculator::EXTRA_NECESARIO, BudgetCalculator::EXTRA_OPCIONAL]),
            ],
            'extras.*.applies_to' => [
                'required',
                Rule::in([BudgetCalculator::BASE_COSTO_BASE, BudgetCalculator::BASE_BASE_MAS_EXTRAS]),
            ],
            'extras.*.active' => ['required', 'boolean'],
        ];
    }
}
