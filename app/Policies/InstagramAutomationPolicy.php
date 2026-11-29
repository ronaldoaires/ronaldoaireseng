<?php

namespace App\Policies;

use App\Models\InstagramAutomation;
use App\Models\User;

class InstagramAutomationPolicy
{
    // The automations speak as the owner's Instagram account: superadmin only.

    public function viewAny(User $user): bool
    {
        return $user->isSuperAdmin();
    }

    public function view(User $user, InstagramAutomation $record): bool
    {
        return $user->isSuperAdmin();
    }

    public function create(User $user): bool
    {
        return $user->isSuperAdmin();
    }

    public function update(User $user, InstagramAutomation $record): bool
    {
        return $user->isSuperAdmin();
    }

    public function delete(User $user, InstagramAutomation $record): bool
    {
        return $user->isSuperAdmin();
    }
}
