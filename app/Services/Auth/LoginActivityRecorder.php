<?php

namespace App\Services\Auth;

use App\Models\AdminUser;
use App\Models\LoginActivity;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;

class LoginActivityRecorder
{
    public function recordAdmin(AdminUser $admin, Request $request): void
    {
        $this->store([
            'user_type' => 'admin',
            'admin_user_id' => $admin->id,
            'user_id' => null,
        ], $request);
    }

    /**
     * Audit a detected refresh-token REUSE (a consumed token replayed outside
     * the grace window), which has just revoked the whole token family.
     *
     * DELIBERATELY WRITES NO `login_activities` ROW. That table can only express
     * a SUCCESSFUL sign-in: `user_type` is enum('admin','member','api') with no
     * security-event slot, and there is no event_type / outcome / family column.
     * Writing a reuse attempt as a `user_type = 'api'` row would record an ATTACK
     * as a successful API login — corrupting the very audit trail an operator
     * consults after a compromise, and inflating a member's visible login
     * history with sessions they never had.
     *
     * So the audit goes to the dedicated `security` log channel instead, where a
     * reuse event can be expressed honestly and carry the family_id (the field
     * that actually identifies the compromised lineage). The refresh PLAINTEXT is
     * never logged. If this ever needs to be queryable in-app, the right fix is a
     * purpose-built security_events table — not overloading login_activities.
     */
    public function recordRefreshReuse(User $user, string $familyId, Request $request): void
    {
        Log::channel('security')->warning('Refresh token reuse detected — token family revoked', [
            'event' => 'refresh_token_reuse',
            'user_id' => $user->id,
            'family_id' => $familyId,
            'ip' => $request->ip(),
            'user_agent' => $request->userAgent(),
        ]);
    }

    public function recordMember(User $user, Request $request): void
    {
        $this->store([
            'user_type' => 'member',
            'user_id' => $user->id,
            'admin_user_id' => null,
        ], $request);
    }

    public function recordApi(User $user, Request $request): void
    {
        $this->store([
            'user_type' => 'api',
            'user_id' => $user->id,
            'admin_user_id' => null,
        ], $request);
    }

    /**
     * @param  array<string, int|null|string>  $attributes
     */
    private function store(array $attributes, Request $request): void
    {
        LoginActivity::query()->create([
            ...$attributes,
            'ip_address' => $request->ip(),
            'user_agent' => $request->userAgent(),
            'logged_in_at' => now(),
        ]);
    }
}
