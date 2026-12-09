<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class CodSignature extends Model
{
    use HasFactory;

    protected $fillable = [
        'cod_id',
        'signed_by_user_id',
        'signer_name',
        'signed_at',
        'integrity_hash',
        'payload_snapshot',
    ];

    protected function casts(): array
    {
        return [
            'signed_at' => 'datetime',
            'payload_snapshot' => 'array',
        ];
    }

    public function cod(): BelongsTo
    {
        return $this->belongsTo(Cod::class);
    }

    public function signedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'signed_by_user_id');
    }
}
