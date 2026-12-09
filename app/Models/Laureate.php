<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Laureate extends Model
{
    use HasFactory;

    protected $fillable = [
        'laureate_period_id',
        'cod_id',
        'rank',
        'selected_by_user_id',
        'selected_at',
    ];

    protected function casts(): array
    {
        return [
            'rank' => 'integer',
            'selected_at' => 'datetime',
        ];
    }

    public function period(): BelongsTo
    {
        return $this->belongsTo(LaureatePeriod::class, 'laureate_period_id');
    }

    public function cod(): BelongsTo
    {
        return $this->belongsTo(Cod::class);
    }

    public function selectedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'selected_by_user_id');
    }
}
