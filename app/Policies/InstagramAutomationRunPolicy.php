<?php

namespace App\Policies;

use App\Models\InstagramAutomationRun;
use App\Models\User;

class InstagramAutomationRunPolicy
{
    // Dispatch history holds commenters' data: superadmin only, read-only.

    public function viewAny(User $user): bool
    {
        return $user->isSuperAdmin();
    }

    public function view(User $user, InstagramAutomationRun $record): bool
    {
        return $user->isSuperAdmin();
    }

    public function create(User $user): bool
    {
        return false;
    }

    public function update(User $user, InstagramAutomationRun $record): bool
    {
        return false;
    }

    public function delete(User $user, InstagramAutomationRun $record): bool
    {
        return false;
    }
}
