<?php

namespace App\Policies;

use App\Models\SavedReply;
use App\Models\User;

class SavedReplyPolicy
{
    // The texts go out as the owner's own comments: superadmin only.

    public function viewAny(User $user): bool
    {
        return $user->isSuperAdmin();
    }

    public function view(User $user, SavedReply $record): bool
    {
        return $user->isSuperAdmin();
    }

    public function create(User $user): bool
    {
        return $user->isSuperAdmin();
    }

    public function update(User $user, SavedReply $record): bool
    {
        return $user->isSuperAdmin();
    }

    public function delete(User $user, SavedReply $record): bool
    {
        return $user->isSuperAdmin();
    }
}
