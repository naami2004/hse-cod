<?php

namespace App\Models;

use App\Models\Concerns\HasReferenceNames;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class CodType extends Model
{
    use HasFactory, HasReferenceNames;

    protected $fillable = [
        'code',
        'name_fr',
        'name_en',
        'name_ar',
        'paper_case_code',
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

    public function cods(): HasMany
    {
        return $this->hasMany(Cod::class);
    }
}
