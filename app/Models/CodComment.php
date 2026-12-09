<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class CodComment extends Model
{
    use HasFactory;

    protected $fillable = [
        'cod_id',
        'user_id',
        'body',
    ];

    public function cod(): BelongsTo
    {
        return $this->belongsTo(Cod::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
