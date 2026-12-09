<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Manual status change by an HSE inspector or an administrator (§4.2).
 */
class TransitionCodStatusRequest extends FormRequest
{
    public function authorize(): bool
    {
        return (bool) $this->user()?->can('transition', $this->route('cod'));
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return [
            'status_id' => ['required', 'integer', Rule::exists('cod_statuses', 'id')->where('is_active', true)],
            'reason' => ['nullable', 'string', 'max:500'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'status_id' => __('cod.fields.status'),
            'reason' => __('cod.workflow.reason'),
        ];
    }
}
