<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Append-only status history: no update or delete route ever exposes this model.
 */
class CodStatusHistory extends Model
{
    use HasFactory;

    /**
     * The table is named `cod_status_history` (append-only log), not the
     * inflector's plural `cod_status_histories`.
     */
    protected $table = 'cod_status_history';

    public const UPDATED_AT = null;

    protected $fillable = [
        'cod_id',
        'from_status_id',
        'to_status_id',
        'actor_user_id',
        'reason',
    ];

    public function cod(): BelongsTo
    {
        return $this->belongsTo(Cod::class);
    }

    public function fromStatus(): BelongsTo
    {
        return $this->belongsTo(CodStatus::class, 'from_status_id');
    }

    public function toStatus(): BelongsTo
    {
        return $this->belongsTo(CodStatus::class, 'to_status_id');
    }

    public function actor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'actor_user_id');
    }
}
