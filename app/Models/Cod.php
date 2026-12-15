<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class Cod extends Model
{
    use HasFactory;

    /**
     * "cod" is uncountable for the inflector, so the table name is explicit.
     */
    protected $table = 'cods';

    /**
     * Numbering columns are written by CodNumberGenerator (V2), never mass assigned.
     */
    protected $guarded = [
        'id',
        'number',
        'number_year',
        'number_seq',
    ];

    protected function casts(): array
    {
        return [
            'observed_date' => 'date',
            'hse_informed' => 'boolean',
            'potential_risk_gte3' => 'boolean',
            'other_case' => 'boolean',
            'is_anonymous' => 'boolean',
            'closed_at' => 'datetime',
            'number_year' => 'integer',
            'number_seq' => 'integer',
        ];
    }

    public function type(): BelongsTo
    {
        return $this->belongsTo(CodType::class, 'cod_type_id');
    }

    public function status(): BelongsTo
    {
        return $this->belongsTo(CodStatus::class, 'status_id');
    }

    public function site(): BelongsTo
    {
        return $this->belongsTo(Site::class);
    }

    public function location(): BelongsTo
    {
        return $this->belongsTo(Location::class);
    }

    public function observerDepartment(): BelongsTo
    {
        return $this->belongsTo(Department::class, 'observer_department_id');
    }

    public function responsibleDepartment(): BelongsTo
    {
        return $this->belongsTo(Department::class, 'responsible_department_id');
    }

    public function initiator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'initiator_id');
    }

    public function closedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'closed_by_user_id');
    }

    public function attachments(): HasMany
    {
        return $this->hasMany(CodAttachment::class)->orderBy('sort_order');
    }

    /**
     * Internal HSE files: only ever loaded in the privileged branch of the
     * COD detail view (see CodController::show). Never eager-load elsewhere.
     */
    public function internalAttachments(): HasMany
    {
        return $this->hasMany(CodInternalAttachment::class)
            ->orderBy('created_at')
            ->orderBy('id');
    }

    public function comments(): HasMany
    {
        return $this->hasMany(CodComment::class);
    }

    public function statusHistory(): HasMany
    {
        return $this->hasMany(CodStatusHistory::class);
    }

    public function signature(): HasOne
    {
        return $this->hasOne(CodSignature::class);
    }

    public function departmentLinks(): HasMany
    {
        return $this->hasMany(CodDepartmentLink::class);
    }

    public function activeDepartmentLink(): HasOne
    {
        return $this->hasOne(CodDepartmentLink::class)
            ->whereNull('revoked_at')
            ->latestOfMany();
    }
}
