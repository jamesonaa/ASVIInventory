<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** A customer or site that warehouse staff deliver items to. */
class Client extends Model
{
    protected $fillable = ['name', 'contact_person', 'contact_mobile', 'address', 'notes', 'created_by', 'email', 'site_address', 'owner_id'];

    public function deliveries(): HasMany
    {
        return $this->hasMany(Delivery::class);
    }

    public function jobOrders(): HasMany
    {
        return $this->hasMany(JobOrder::class);
    }

    public function owner(): BelongsTo
    {
        return $this->belongsTo(User::class, 'owner_id');
    }
}
