<?php

namespace App\Models;

use App\Models\Concerns\HasReferenceNames;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Site extends Model
{
    use HasFactory, HasReferenceNames;

    /**
     * Fallback site: the COD location is free text instead of a `locations` row.
     */
    public const CODE_OTHER = 'AUTRE';

    protected $fillable = [
        'code',
        'name_fr',
        'name_en',
        'name_ar',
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

    public function locations(): HasMany
    {
        return $this->hasMany(Location::class);
    }

    public function cods(): HasMany
    {
        return $this->hasMany(Cod::class);
    }

    public function isOther(): bool
    {
        return $this->code === self::CODE_OTHER;
    }
}
