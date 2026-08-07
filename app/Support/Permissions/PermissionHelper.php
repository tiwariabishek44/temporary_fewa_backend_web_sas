<?php

namespace App\Support\Permissions;

use App\Models\AdminUser;
use Illuminate\Contracts\Auth\Authenticatable;

class PermissionHelper
{
    public static function adminCan(?Authenticatable $user, string $ability): bool
    {
        if (! $user instanceof AdminUser) {
            return false;
        }

        if (! $user->is_active) {
            return false;
        }

        return $user->hasPermission($ability);
    }
}
