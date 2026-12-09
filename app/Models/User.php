<?php

namespace App\Models;

use App\Enums\UserRole;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;

class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, Notifiable;

    protected $fillable = [
        'ad_guid',
        'username',
        'display_name',
        'email',
        'department_id',
        'service',
        'role',
        'is_local_admin',
        'is_active',
        'locale',
        'theme',
        'password',
        'last_login_at',
    ];

    protected $hidden = [
        'password',
        'remember_token',
    ];

    protected function casts(): array
    {
        return [
            'role' => UserRole::class,
            'is_local_admin' => 'boolean',
            'is_active' => 'boolean',
            'last_login_at' => 'datetime',
            'password' => 'hashed',
        ];
    }

    public function department(): BelongsTo
    {
        return $this->belongsTo(Department::class);
    }

    /**
     * CODs created by this user (anonymous CODs have no initiator).
     */
    public function cods(): HasMany
    {
        return $this->hasMany(Cod::class, 'initiator_id');
    }

    public function isAdmin(): bool
    {
        return $this->role === UserRole::Admin;
    }

    public function isInspector(): bool
    {
        return $this->role === UserRole::HseInspector;
    }

    /**
     * A locally managed inspector: a users row with the inspector role, no
     * directory guid and not the permanent local administrator.
     */
    public function isLocalInspector(): bool
    {
        return $this->role === UserRole::HseInspector && ! $this->is_local_admin && empty($this->ad_guid);
    }

    public function hasRole(UserRole|string ...$roles): bool
    {
        foreach ($roles as $role) {
            $role = $role instanceof UserRole ? $role : UserRole::tryFrom($role);

            if ($role !== null && $this->role === $role) {
                return true;
            }
        }

        return false;
    }

    public function canViewAllCods(): bool
    {
        return $this->role?->canViewAllCods() ?? false;
    }
}
