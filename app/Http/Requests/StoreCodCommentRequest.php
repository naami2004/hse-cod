<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/**
 * Internal HSE comment on a COD (spec §8.4).
 */
class StoreCodCommentRequest extends FormRequest
{
    public const MAX_LENGTH = 5000;

    public function authorize(): bool
    {
        return (bool) $this->user()?->can('comment', $this->route('cod'));
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return [
            'body' => ['required', 'string', 'max:'.self::MAX_LENGTH],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return ['body' => __('cod.show.comment_label')];
    }
}
