<?php

namespace App\Models;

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

    /**
     * @var list<string>
     */
    protected $fillable = [
        'role_id',
        'name',
        'email',
        'password',
        'is_active',
    ];

    /**
     * @var list<string>
     */
    protected $hidden = [
        'password',
        'remember_token',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'is_active' => 'boolean',
        ];
    }

    public function role(): BelongsTo
    {
        return $this->belongsTo(Role::class);
    }

    public function stockTransactions(): HasMany
    {
        return $this->hasMany(StockTransaction::class);
    }

    public function materialRequests(): HasMany
    {
        return $this->hasMany(MaterialRequest::class, 'requested_by');
    }

    public function approvedMaterialRequests(): HasMany
    {
        return $this->hasMany(MaterialRequest::class, 'approved_by');
    }

    public function physicalCounts(): HasMany
    {
        return $this->hasMany(PhysicalCount::class, 'counted_by');
    }

    /**
     * Check whether the user holds any of the given role slugs or names.
     *
     * @param  string|array<int, string>  $roles
     */
    public function hasRole(string|array $roles): bool
    {
        $role = $this->role;
        if (! $role) {
            return false;
        }

        $allowed = is_array($roles) ? $roles : [$roles];

        return in_array($role->slug, $allowed, true)
            || in_array($role->name, $allowed, true);
    }

    public function isAdmin(): bool
    {
        return $this->hasRole(Role::SLUG_ADMIN);
    }
}
