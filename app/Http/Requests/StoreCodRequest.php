<?php

namespace App\Http\Requests;

use App\Models\Location;
use App\Models\Site;
use App\Services\AnonymousCaptcha;
use Closure;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/**
 * COD creation, authenticated or anonymous (spec §5.1, §8.2, §8.7).
 */
class StoreCodRequest extends FormRequest
{
    public const MAX_PHOTOS = 4;

    public const MAX_PHOTO_KILOBYTES = 20480;

    public const PHOTO_MIME_TYPES = ['image/jpeg', 'image/png', 'image/webp', 'image/heic', 'image/heif'];

    private const NARRATIVE_FIELDS = ['observation', 'immediate_corrective_actions', 'improvement_proposal'];

    public function authorize(): bool
    {
        return true;
    }

    /**
     * A guest is always anonymous; a signed-in user may choose to be.
     */
    public function isAnonymous(): bool
    {
        return $this->user() === null || $this->boolean('anonymous');
    }

    protected function prepareForValidation(): void
    {
        $normalised = [];

        // Browsers count a line break as one character but submit CRLF.
        foreach (self::NARRATIVE_FIELDS as $field) {
            if (is_string($this->input($field))) {
                $normalised[$field] = str_replace(["\r\n", "\r"], "\n", $this->input($field));
            }
        }

        $this->merge($normalised);
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        $max = (int) config('cod.text_max_length', 300);
        $anonymous = $this->isAnonymous();
        $otherSite = $this->siteIsOther();

        $rules = [
            'anonymous' => ['sometimes', 'boolean'],
            'cod_type_id' => ['required', 'integer', Rule::exists('cod_types', 'id')->where('is_active', true)],
            'site_id' => ['required', 'integer', Rule::exists('sites', 'id')->where('is_active', true)],
            'location_id' => $otherSite
                ? ['nullable']
                : ['required', 'integer', Rule::exists('locations', 'id')->where('is_active', true)],
            'location_free_text' => $otherSite
                ? ['required', 'string', 'max:150']
                : ['nullable', 'string', 'max:150'],
            'observed_date' => ['required', 'date_format:Y-m-d', 'before_or_equal:tomorrow'],
            'observed_time' => ['required', 'date_format:H:i'],
            'observation' => ['required', 'string', 'max:'.$max],
            'immediate_corrective_actions' => ['nullable', 'string', 'max:'.$max],
            'hse_informed' => ['required', 'boolean'],
            'improvement_proposal' => ['nullable', 'string', 'max:'.$max],
            'observer_name' => $anonymous ? ['nullable'] : ['required', 'string', 'max:150'],
            'observer_department_id' => $anonymous
                ? ['nullable']
                : ['required', 'integer', Rule::exists('departments', 'id')->where('is_active', true)],
            'observer_service' => $anonymous ? ['nullable'] : ['nullable', 'string', 'max:150'],
            'photos' => ['nullable', 'array', 'max:'.self::MAX_PHOTOS],
            'photos.*' => [
                'file',
                'mimes:jpeg,jpg,png,webp,heic,heif',
                'mimetypes:'.implode(',', (array) config('cod.images.accept_mimes', self::PHOTO_MIME_TYPES)),
                'max:'.(int) ((int) config('cod.images.max_upload_bytes', self::MAX_PHOTO_KILOBYTES * 1024) / 1024),
                $this->isRealImage(),
            ],
        ];

        if ($anonymous) {
            // Honeypot: humans never see this field, so it must stay empty.
            $rules['website'] = ['prohibited'];
            $rules['captcha'] = ['required', $this->captchaMatches()];
        }

        return $rules;
    }

    public function after(): array
    {
        return [
            function (Validator $validator): void {
                if ($validator->errors()->hasAny(['site_id', 'location_id']) || $this->siteIsOther()) {
                    return;
                }

                $belongs = Location::query()
                    ->whereKey($this->input('location_id'))
                    ->where('site_id', $this->input('site_id'))
                    ->exists();

                if (! $belongs) {
                    $validator->errors()->add('location_id', __('cod.messages.location_mismatch'));
                }
            },
        ];
    }

    protected function passedValidation(): void
    {
        if ($this->isAnonymous()) {
            app(AnonymousCaptcha::class)->consume($this->session());
        }
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'cod_type_id' => __('cod.fields.type'),
            'site_id' => __('cod.fields.site'),
            'location_id' => __('cod.fields.location'),
            'location_free_text' => __('cod.fields.location_free_text'),
            'observed_date' => __('cod.fields.observed_date'),
            'observed_time' => __('cod.fields.observed_time'),
            'observation' => __('cod.fields.observation'),
            'immediate_corrective_actions' => __('cod.fields.immediate_corrective_actions'),
            'hse_informed' => __('cod.fields.hse_informed'),
            'improvement_proposal' => __('cod.fields.improvement_proposal'),
            'observer_name' => __('cod.fields.observer_name'),
            'observer_department_id' => __('cod.fields.observer_department'),
            'observer_service' => __('cod.fields.observer_service'),
            'photos' => __('cod.fields.photos'),
            'photos.*' => __('cod.fields.photos'),
            'captcha' => __('cod.fields.captcha'),
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'website.prohibited' => __('cod.messages.captcha_invalid'),
            'photos.max' => __('cod.messages.photo_count', ['max' => self::MAX_PHOTOS]),
            'photos.*.mimes' => __('cod.messages.photo_invalid'),
            'photos.*.mimetypes' => __('cod.messages.photo_invalid'),
            'photos.*.max' => __('cod.messages.photo_size', [
                'max' => (int) (((int) config('cod.images.max_upload_bytes', self::MAX_PHOTO_KILOBYTES * 1024)) / 1048576),
            ]),
        ];
    }

    private function siteIsOther(): bool
    {
        $siteId = $this->input('site_id');

        if (! is_scalar($siteId) || ! ctype_digit((string) $siteId)) {
            return false;
        }

        return Site::query()->whereKey((int) $siteId)->where('code', Site::CODE_OTHER)->exists();
    }

    /**
     * The declared MIME type is not enough: the bytes must decode as an image.
     * HEIC/HEIF (phone photos) is recognised by its `ftyp` box brand, which
     * getimagesize does not report on every PHP build.
     */
    private function isRealImage(): Closure
    {
        return function (string $attribute, mixed $value, Closure $fail): void {
            $path = is_object($value) && method_exists($value, 'getRealPath') ? $value->getRealPath() : false;
            $info = $path ? @getimagesize($path) : false;

            if ($info !== false && in_array($info['mime'] ?? '', self::PHOTO_MIME_TYPES, true)) {
                return;
            }

            if ($path && $this->isHeicFile($path)) {
                return;
            }

            $fail(__('cod.messages.photo_invalid'));
        };
    }

    private function isHeicFile(string $path): bool
    {
        $handle = @fopen($path, 'rb');

        if ($handle === false) {
            return false;
        }

        $head = (string) fread($handle, 16);
        fclose($handle);

        if (strlen($head) < 12 || substr($head, 4, 4) !== 'ftyp') {
            return false;
        }

        return in_array(substr($head, 8, 4), ['heic', 'heix', 'hevc', 'heim', 'heis', 'hevm', 'hevs', 'mif1', 'mif2'], true);
    }

    private function captchaMatches(): Closure
    {
        return function (string $attribute, mixed $value, Closure $fail): void {
            if (! app(AnonymousCaptcha::class)->check($this->session(), $value)) {
                $fail(__('cod.messages.captcha_invalid'));
            }
        };
    }
}
