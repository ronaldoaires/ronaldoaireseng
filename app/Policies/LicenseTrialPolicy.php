<?php

namespace App\Policies;

use App\Models\LicenseTrial;
use App\Models\User;

class LicenseTrialPolicy
{
    // Trials hold e-mails: superadmin only. They are created by the
    // spreadsheets, never by hand in the panel.

    public function viewAny(User $user): bool
    {
        return $user->isSuperAdmin();
    }

    public function view(User $user, LicenseTrial $trial): bool
    {
        return $user->isSuperAdmin();
    }

    public function create(User $user): bool
    {
        return false;
    }

    public function update(User $user, LicenseTrial $trial): bool
    {
        return false;
    }

    // Kept so a person's e-mail can be erased on request (LGPD).
    public function delete(User $user, LicenseTrial $trial): bool
    {
        return $user->isSuperAdmin();
    }
}
