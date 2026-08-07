<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class PasswordController extends Controller
{
    public function update(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'current_password' => ['required', 'string'],
            'password' => ['required', 'string', 'min:8', 'confirmed'],
        ]);

        $admin = $request->user('admin');

        if (! Hash::check($validated['current_password'], $admin->password)) {
            throw ValidationException::withMessages([
                'current_password' => [__('The current password is incorrect.')],
            ]);
        }

        // Persist the new password and rotate the remember-me token so any
        // stored "remember me" cookie on another device stops working.
        $admin->forceFill([
            'password' => Hash::make($validated['password']),
            'remember_token' => Str::random(60),
        ])->save();

        // Compromise-recovery (audit finding MEDIUM). Two mechanisms combine:
        //   - The remember_token rotation (above) kills persistent "remember me"
        //     cookies on this admin's other devices.
        //   - logoutOtherDevices() force-rehashes the password and re-stamps THIS
        //     session's hash so the current session survives, while every sibling
        //     ACTIVE admin session now holds a stale hash and is torn down on its
        //     next request by the stock `auth.session` middleware
        //     (Illuminate\Session\Middleware\AuthenticateSession), registered into
        //     the `web` group by bootstrap/app.php's authenticateSessions().
        //     It covers the ADMIN guard: `auth:admin` calls shouldUse('admin'), so
        //     `admin` is the default guard by the time that middleware runs and it
        //     keys on `password_hash_admin`. No guard-specific variant is needed —
        //     one was tried and caused a mass logout; see bootstrap/app.php.
        Auth::guard('admin')->logoutOtherDevices($validated['password']);

        return response()->json(['message' => __('Password changed successfully.')]);
    }
}
