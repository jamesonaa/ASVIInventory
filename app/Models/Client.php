<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** A customer or site that warehouse staff deliver items to. */
class Client extends Model
{
    protected $fillable = ['name', 'contact_person', 'contact_mobile', 'address', 'notes', 'created_by'];

    public function deliveries(): HasMany
    {
        return $this->hasMany(Delivery::class);
    }
}
