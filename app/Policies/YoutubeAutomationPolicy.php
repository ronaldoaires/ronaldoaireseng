<?php

namespace App\Policies;

use App\Models\User;
use App\Models\YoutubeAutomation;

class YoutubeAutomationPolicy
{
    // The automations speak as the owner's YouTube channel: superadmin only.

    public function viewAny(User $user): bool
    {
        return $user->isSuperAdmin();
    }

    public function view(User $user, YoutubeAutomation $record): bool
    {
        return $user->isSuperAdmin();
    }

    public function create(User $user): bool
    {
        return $user->isSuperAdmin();
    }

    public function update(User $user, YoutubeAutomation $record): bool
    {
        return $user->isSuperAdmin();
    }

    public function delete(User $user, YoutubeAutomation $record): bool
    {
        return $user->isSuperAdmin();
    }
}
