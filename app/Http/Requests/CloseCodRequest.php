<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Closure: the signer name and the preventive actions are mandatory, because
 * the closure is signed (architecture §4.3).
 */
class CloseCodRequest extends FormRequest
{
    public function authorize(): bool
    {
        return (bool) $this->user()?->can('close', $this->route('cod'));
    }

    protected function prepareForValidation(): void
    {
        $this->merge([
            'potential_risk_gte3' => $this->boolean('potential_risk_gte3'),
            'other_case' => $this->boolean('other_case'),
        ]);
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        $max = (int) config('cod.text_max_length', 300);

        return [
            'closure_name' => ['required', 'string', 'max:150'],
            'preventive_curative_actions' => ['required', 'string', 'max:'.$max],
            'responsible_department_id' => ['nullable', 'integer', Rule::exists('departments', 'id')->where('is_active', true)],
            'potential_risk_gte3' => ['boolean'],
            'reveil_report_number' => ['nullable', 'string', 'max:100'],
            'other_case' => ['boolean'],
            'other_case_details' => ['nullable', 'string', 'max:'.$max],
            'reason' => ['nullable', 'string', 'max:500'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'closure_name' => __('cod.fields.closure_name'),
            'preventive_curative_actions' => __('cod.fields.preventive_curative_actions'),
            'responsible_department_id' => __('cod.fields.responsible_department'),
            'reason' => __('cod.workflow.reason'),
        ];
    }
}
