<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class CodAttachment extends Model
{
    use HasFactory;

    protected $fillable = [
        'cod_id',
        'disk',
        'path',
        'original_name',
        'stored_name',
        'mime_type',
        'size_bytes',
        'uploaded_by_user_id',
        'sort_order',
    ];

    protected function casts(): array
    {
        return [
            'size_bytes' => 'integer',
            'sort_order' => 'integer',
        ];
    }

    public function cod(): BelongsTo
    {
        return $this->belongsTo(Cod::class);
    }

    public function uploadedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'uploaded_by_user_id');
    }
}
