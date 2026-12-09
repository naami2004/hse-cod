<?php

namespace App\Models;

use App\Models\Concerns\HasReferenceNames;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class CodStatus extends Model
{
    use HasFactory, HasReferenceNames;

    public const CODE_LANCE = 'lance';

    public const CODE_EN_COURS = 'en_cours';

    public const CODE_AFFECTEE = 'affectee';

    public const CODE_CLOTUREE = 'cloturee';

    public const CODE_ANNULEE = 'annulee';

    protected $fillable = [
        'code',
        'name_fr',
        'name_en',
        'name_ar',
        'color',
        'is_terminal',
        'is_active',
        'sort_order',
    ];

    protected function casts(): array
    {
        return [
            'is_terminal' => 'boolean',
            'is_active' => 'boolean',
            'sort_order' => 'integer',
        ];
    }

    public function cods(): HasMany
    {
        return $this->hasMany(Cod::class, 'status_id');
    }
}
