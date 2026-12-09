<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class CodDepartmentLink extends Model
{
    use HasFactory;

    protected $fillable = [
        'cod_id',
        'department_id',
        'token_hash',
        'token_encrypted',
        'expires_at',
        'revoked_at',
        'first_accessed_at',
        'submitted_at',
        'last_accessed_at',
        'created_by_user_id',
    ];

    protected $hidden = [
        'token_hash',
        'token_encrypted',
    ];

    protected function casts(): array
    {
        return [
            'expires_at' => 'datetime',
            'revoked_at' => 'datetime',
            'first_accessed_at' => 'datetime',
            'submitted_at' => 'datetime',
            'last_accessed_at' => 'datetime',
        ];
    }

    public function cod(): BelongsTo
    {
        return $this->belongsTo(Cod::class);
    }

    public function department(): BelongsTo
    {
        return $this->belongsTo(Department::class);
    }

    public function createdBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by_user_id');
    }
}
