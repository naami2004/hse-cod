<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class LaureatePeriod extends Model
{
    use HasFactory;

    protected $fillable = [
        'year',
        'label',
        'start_date',
        'end_date',
        'is_closed',
        'closed_at',
        'created_by_user_id',
    ];

    protected function casts(): array
    {
        return [
            'year' => 'integer',
            'start_date' => 'date',
            'end_date' => 'date',
            'is_closed' => 'boolean',
            'closed_at' => 'datetime',
        ];
    }

    public function laureates(): HasMany
    {
        return $this->hasMany(Laureate::class)->orderBy('rank');
    }

    public function createdBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by_user_id');
    }
}
