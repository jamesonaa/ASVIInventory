<?php

namespace App\Policies;

use App\Models\Item;
use App\Models\Role;
use App\Models\User;

class ItemPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->hasRole([Role::SLUG_ADMIN, Role::SLUG_STAFF, Role::SLUG_CREW_LEAD, Role::SLUG_WAREHOUSE]);
    }

    public function view(User $user, Item $item): bool
    {
        return $this->viewAny($user);
    }

    public function create(User $user): bool
    {
        return $user->hasRole([Role::SLUG_ADMIN, Role::SLUG_STAFF]);
    }

    public function update(User $user, Item $item): bool
    {
        return $user->hasRole([Role::SLUG_ADMIN, Role::SLUG_STAFF]);
    }

    public function delete(User $user, Item $item): bool
    {
        return $user->hasRole([Role::SLUG_ADMIN, Role::SLUG_STAFF]);
    }
}
