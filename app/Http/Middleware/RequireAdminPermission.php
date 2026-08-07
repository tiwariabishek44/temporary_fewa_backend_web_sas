<?php

namespace App\Http\Middleware;

use App\Support\Permissions\PermissionHelper;
use Closure;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class RequireAdminPermission
{
    /**
     * Gate an admin route on one permission — or, when several are given,
     * on ANY ONE of them (`admin.permission:a,b,c`).
     *
     * The "any of" form exists for tabbed hosts whose tabs are individually
     * permissioned: `/admin/medicines/{tab?}` carries manage|import|moderate|settings
     * and MedicinesPage::TABS decides what the admin actually sees. Gating such a
     * host on a single permission locks out admins who legitimately hold only one
     * of the others (an admin with just `medicines.settings` could not reach the
     * Settings tab at all).
     *
     * Single-argument callers are unchanged, including their per-permission
     * `permissions.messages.<ability>` copy.
     */
    public function handle(Request $request, Closure $next, string ...$abilities): Response
    {
        $user = auth('admin')->user();

        foreach ($abilities as $ability) {
            if (PermissionHelper::adminCan($user, $ability)) {
                return $next($request);
            }
        }

        throw new AuthorizationException($this->message($abilities));
    }

    /**
     * @param  list<string>  $abilities
     */
    private function message(array $abilities): string
    {
        if (count($abilities) === 1) {
            $ability = $abilities[0];
            $messageKey = "permissions.messages.$ability";
            $message = trans($messageKey);

            if ($message !== $messageKey) {
                return $message;
            }
        }

        return trans('permissions.messages.generic', ['permission' => implode(', ', $abilities)]);
    }
}
