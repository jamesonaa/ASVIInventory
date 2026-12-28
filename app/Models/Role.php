<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Role extends Model
{
    use HasFactory;

    public const SLUG_ADMIN = 'admin';

    public const SLUG_CREW_LEAD = 'crew_lead';

    public const SLUG_STAFF = 'staff';

    public const SLUG_WAREHOUSE = 'warehouse';

    /** Sales: makes the job order from the approved BOQ and hands it to the secretary. */
    public const SLUG_PROJECT_OWNER = 'project_owner';

    /** Receives and books job orders, keeps client profiles, asks suppliers for quotations. */
    public const SLUG_SECRETARY = 'secretary';

    public const SLUG_TECHNICAL = 'technical';

    protected $fillable = [
        'name',
        'slug',
        'description',
    ];

    public function users(): HasMany
    {
        return $this->hasMany(User::class);
    }
}
