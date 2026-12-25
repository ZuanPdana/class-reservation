<?php

namespace App\Policies;

use App\Models\Room;
use App\Models\User;
use Illuminate\Auth\Access\Response;

class RoomPolicy
{
    public function controlLock(User $user, Room $room): Response
    {
        return $user->is_active && ($user->isAdmin() || ($user->isManager() && $user->managesRoom($room)))
            ? Response::allow()
            : Response::denyAsNotFound();
    }
}
