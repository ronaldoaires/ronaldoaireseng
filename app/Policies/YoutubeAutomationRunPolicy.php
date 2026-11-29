<?php

namespace App\Policies;

use App\Models\User;
use App\Models\YoutubeAutomationRun;

class YoutubeAutomationRunPolicy
{
    // Dispatch history holds commenters' data: superadmin only, read-only.

    public function viewAny(User $user): bool
    {
        return $user->isSuperAdmin();
    }

    public function view(User $user, YoutubeAutomationRun $record): bool
    {
        return $user->isSuperAdmin();
    }

    public function create(User $user): bool
    {
        return false;
    }

    public function update(User $user, YoutubeAutomationRun $record): bool
    {
        return false;
    }

    public function delete(User $user, YoutubeAutomationRun $record): bool
    {
        return false;
    }
}
