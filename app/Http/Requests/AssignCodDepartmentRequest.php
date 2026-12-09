<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Assignment of the department in charge, with the HSE fields it usually
 * carries (spec §8.5).
 */
class AssignCodDepartmentRequest extends FormRequest
{
    public function authorize(): bool
    {
        return (bool) $this->user()?->can('assign', $this->route('cod'));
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
            'department_id' => ['required', 'integer', Rule::exists('departments', 'id')->where('is_active', true)],
            'preventive_curative_actions' => ['nullable', 'string', 'max:'.$max],
            'potential_risk_gte3' => ['boolean'],
            'reveil_report_number' => ['nullable', 'string', 'max:100'],
            'other_case' => ['boolean'],
            'other_case_details' => ['nullable', 'string', 'max:'.$max],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'department_id' => __('cod.fields.responsible_department'),
            'preventive_curative_actions' => __('cod.fields.preventive_curative_actions'),
            'potential_risk_gte3' => __('cod.fields.potential_risk_gte3'),
            'reveil_report_number' => __('cod.fields.reveil_report_number'),
            'other_case' => __('cod.fields.other_case'),
            'other_case_details' => __('cod.fields.other_case_details'),
        ];
    }
}
