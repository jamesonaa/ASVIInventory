<?php

namespace App\Models;

use App\Services\Dashboard\WorkDashboard;
use App\Support\Access;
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
        'access',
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
            'access' => 'array',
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

    /** @return list<string> the areas this account may use, see App\Support\Access */
    public function areas(): array
    {
        return $this->isAdmin() ? array_keys(Access::AREAS) : ($this->access ?? Access::defaultsFor($this->role?->slug));
    }

    /** @param  string|array<int, string>  $areas  any one of these is enough */
    public function canUse(string|array $areas): bool
    {
        return array_intersect((array) $areas, $this->areas()) !== [];
    }

    /** What ASVI pays its suppliers: Admin only, unless the box is ticked for the account. */
    public function seesSupplierPrices(): bool
    {
        return $this->canUse('supplier_prices');
    }

    /** Something to show on the Dashboard: their work, or the stock figures. */
    public function hasDashboard(): bool
    {
        return $this->canUse([...WorkDashboard::AREAS, 'items']);
    }

    /** The stock figures have their own page when the Dashboard already shows other work. */
    public function hasStockOverview(): bool
    {
        return $this->canUse('items') && $this->canUse(WorkDashboard::AREAS);
    }

    /** Warehouse Staff have their own menu and start page, unless an Admin chose their access box by box. */
    public function usesWarehouseMenu(): bool
    {
        return $this->hasRole(Role::SLUG_WAREHOUSE) && $this->access === null;
    }

    public function isAdmin(): bool
    {
        return $this->hasRole(Role::SLUG_ADMIN);
    }
}
