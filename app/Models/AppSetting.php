<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\Storage;

class AppSetting extends Model
{
    use HasFactory;

    public const KEY_COD_NUMBER_PATTERN = 'cod_number_pattern';

    public const KEY_COMPANY_NAME = 'company_name';

    public const KEY_APP_NAME = 'app_name';

    public const KEY_COMPANY_LOGO_PATH = 'company_logo_path';

    public const KEY_DEFAULT_THEME = 'default_theme';

    public const KEY_DEPARTMENT_LINK_TTL_DAYS = 'department_link_ttl_days';

    public const KEY_NOTIFY_CREATOR = 'notify_creator';

    public const KEY_NOTIFY_INSPECTORS = 'notify_inspectors';

    public const KEY_NOTIFY_ADMINS = 'notify_admins';

    public const KEY_NOTIFY_LAUREATE_THANKS = 'notify_laureate_thanks';

    public const KEY_SYSLOG_ENABLED = 'syslog_enabled';

    public const KEY_SYSLOG_SERVER = 'syslog_server';

    protected $fillable = [
        'key',
        'value',
        'type',
        'updated_by_user_id',
    ];

    public function updatedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'updated_by_user_id');
    }

    /**
     * Typed value for a setting, or the given default when the row is absent.
     */
    public static function getValue(string $key, mixed $default = null): mixed
    {
        $setting = static::query()->where('key', $key)->first();

        if ($setting === null || $setting->value === null) {
            return $default;
        }

        return match ($setting->type) {
            'int' => (int) $setting->value,
            'bool' => filter_var($setting->value, FILTER_VALIDATE_BOOLEAN),
            'json' => json_decode($setting->value, true),
            default => $setting->value,
        };
    }

    /**
     * Upsert a setting. Scalars are stored verbatim; arrays become JSON.
     */
    public static function setValue(string $key, mixed $value, ?int $updatedByUserId = null): void
    {
        $type = 'string';
        $stored = $value;

        if (is_array($value)) {
            $type = 'json';
            $stored = json_encode($value);
        } elseif (is_bool($value)) {
            $type = 'bool';
            $stored = $value ? '1' : '0';
        } elseif (is_int($value)) {
            $type = 'int';
            $stored = (string) $value;
        } elseif ($value !== null) {
            $stored = (string) $value;
        }

        static::query()->updateOrCreate(
            ['key' => $key],
            ['value' => $stored, 'type' => $type, 'updated_by_user_id' => $updatedByUserId],
        );
    }

    /**
     * Public URL of the uploaded company logo, or null when none is stored.
     */
    public static function companyLogoUrl(): ?string
    {
        $path = (string) static::getValue(self::KEY_COMPANY_LOGO_PATH, '');

        if ($path === '') {
            return null;
        }

        $disk = Storage::disk('public');

        if (! $disk->exists($path)) {
            return null;
        }

        return route('brand.logo').'?v='.(int) $disk->lastModified($path);
    }
}
