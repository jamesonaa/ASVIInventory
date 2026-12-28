<?php

namespace App\Policies;

use App\Models\Item;
use App\Models\User;

class ItemPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->canUse('items');
    }

    public function view(User $user, Item $item): bool
    {
        return $this->viewAny($user);
    }

    public function create(User $user): bool
    {
        return $user->canUse('items.edit');
    }

    public function update(User $user, Item $item): bool
    {
        return $user->canUse('items.edit');
    }

    public function delete(User $user, Item $item): bool
    {
        return $user->canUse('items.edit');
    }
}
