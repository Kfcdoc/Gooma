<?php

namespace App\Http\Requests\Audit;

use App\Models\AuditLog;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class IndexAuditLogRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'from' => ['sometimes', 'nullable', 'date_format:Y-m-d'],
            'to' => ['sometimes', 'nullable', 'date_format:Y-m-d', 'after_or_equal:from'],
            'action' => ['sometimes', 'nullable', 'string', Rule::in(AuditLog::ACTIONS)],
            'limit' => ['sometimes', 'integer', 'min:1', 'max:500'],
        ];
    }
}
