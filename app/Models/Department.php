<?php

namespace App\Models;

use App\Models\Concerns\HasReferenceNames;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Department extends Model
{
    use HasFactory, HasReferenceNames;

    protected $fillable = [
        'code',
        'name_fr',
        'name_en',
        'name_ar',
        'notification_emails',
        'is_active',
        'sort_order',
    ];

    protected function casts(): array
    {
        return [
            'is_active' => 'boolean',
            'sort_order' => 'integer',
        ];
    }

    /**
     * Normalise the comma-separated list on every write: trim each address,
     * drop empties and duplicates (case-insensitive, first casing kept).
     * An empty list is stored as null (= no notification for this department).
     * Address validity itself is enforced by form validation, not here.
     */
    protected function notificationEmails(): Attribute
    {
        return Attribute::make(
            set: function ($value): ?string {
                $parts = self::splitEmailList($value === null ? null : (string) $value);

                return $parts === [] ? null : implode(', ', $parts);
            },
        );
    }

    /**
     * Configured notification recipients, ready to dispatch to: valid
     * addresses only, trimmed, de-duplicated case-insensitively.
     *
     * @return array<int, string>
     */
    public function notificationEmailAddresses(): array
    {
        $parts = self::splitEmailList(is_string($this->notification_emails) ? $this->notification_emails : null);

        return array_values(array_filter(
            $parts,
            fn (string $email): bool => filter_var($email, FILTER_VALIDATE_EMAIL) !== false,
        ));
    }

    /**
     * @return array<int, string>
     */
    private static function splitEmailList(?string $value): array
    {
        if ($value === null || trim($value) === '') {
            return [];
        }

        $seen = [];
        $parts = [];

        foreach (explode(',', $value) as $part) {
            $part = trim($part);

            if ($part === '') {
                continue;
            }

            $key = mb_strtolower($part);

            if (isset($seen[$key])) {
                continue;
            }

            $seen[$key] = true;
            $parts[] = $part;
        }

        return $parts;
    }

    public function users(): HasMany
    {
        return $this->hasMany(User::class);
    }
}
