<?php

namespace App\Policies;

use App\Models\MaterialRequest;
use App\Models\Role;
use App\Models\User;

class MaterialRequestPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->hasRole([Role::SLUG_ADMIN, Role::SLUG_STAFF, Role::SLUG_CREW_LEAD]);
    }

    public function view(User $user, MaterialRequest $materialRequest): bool
    {
        if ($user->hasRole([Role::SLUG_ADMIN, Role::SLUG_STAFF])) {
            return true;
        }

        if ($user->hasRole(Role::SLUG_CREW_LEAD)) {
            return $materialRequest->requested_by === $user->id
                || $materialRequest->crew_lead_id === $user->id;
        }

        return false;
    }

    public function create(User $user): bool
    {
        return $user->hasRole([Role::SLUG_ADMIN, Role::SLUG_CREW_LEAD]);
    }

    public function approve(User $user, MaterialRequest $materialRequest): bool
    {
        return $user->isAdmin();
    }

    public function reject(User $user, MaterialRequest $materialRequest): bool
    {
        return $user->isAdmin();
    }

    public function cancel(User $user, MaterialRequest $materialRequest): bool
    {
        if ($user->isAdmin()) {
            return true;
        }

        return $user->hasRole(Role::SLUG_CREW_LEAD)
            && $materialRequest->requested_by === $user->id;
    }
}
