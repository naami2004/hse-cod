<?php

namespace App\Models;

use App\Enums\UserRole;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class AdGroupRole extends Model
{
    use HasFactory;

    protected $fillable = [
        'ad_group_dn_or_name',
        'role',
        'priority',
    ];

    protected function casts(): array
    {
        return [
            'role' => UserRole::class,
            'priority' => 'integer',
        ];
    }

    /**
     * Group names are compared lowercase; full DNs are accepted as well.
     */
    public static function normaliseGroup(string $group): string
    {
        return mb_strtolower(trim($group));
    }
}
