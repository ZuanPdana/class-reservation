<?php

namespace App\Policies;

use App\Models\User;

class UserPolicy
{
    /** Admins manage Pengelola and Penyewa accounts, never other Admin accounts. */
    public function manage(User $admin, User $account): bool
    {
        return $admin->isAdmin() && in_array($account->role, ['Pengelola', 'Penyewa'], true);
    }
}
