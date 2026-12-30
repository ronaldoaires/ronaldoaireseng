<?php

namespace App\Policies;

use App\Models\Mailing;
use App\Models\User;

class MailingPolicy
{
    // Writes to every customer in the owner's name: superadmin only.

    public function viewAny(User $user): bool
    {
        return $user->isSuperAdmin();
    }

    public function view(User $user, Mailing $mailing): bool
    {
        return $user->isSuperAdmin();
    }

    public function create(User $user): bool
    {
        return $user->isSuperAdmin();
    }

    // What was sent stays as it was sent. Duplicate it to send something else.
    public function update(User $user, Mailing $mailing): bool
    {
        return $user->isSuperAdmin() && $mailing->isDraft();
    }

    // The unsubscribe links of the sent e-mails depend on the record.
    public function delete(User $user, Mailing $mailing): bool
    {
        return $user->isSuperAdmin() && $mailing->isDraft();
    }

    /**
     * Pause, resume and retry.
     */
    public function control(User $user, Mailing $mailing): bool
    {
        return $user->isSuperAdmin() && ! $mailing->isDraft();
    }
}
