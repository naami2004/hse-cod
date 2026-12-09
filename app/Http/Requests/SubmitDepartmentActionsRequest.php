<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/**
 * Public department page: a department only ever fills the preventive and
 * curative actions (spec §8.8).
 */
class SubmitDepartmentActionsRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return [
            'preventive_curative_actions' => ['required', 'string', 'max:'.(int) config('cod.text_max_length', 300)],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return ['preventive_curative_actions' => __('cod.fields.preventive_curative_actions')];
    }
}
