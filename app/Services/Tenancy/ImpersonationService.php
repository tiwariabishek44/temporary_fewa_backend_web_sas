<?php

namespace App\Services\Tenancy;

use App\Models\ImpersonationLog;
use App\Models\SuperadminUser;
use App\Models\Tenant;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use RuntimeException;

class ImpersonationService
{
    public const TOKEN_TTL_SECONDS = 300; // 5 minutes

    /**
     * Issue a one-time impersonation token. The superadmin's browser is then
     * redirected at the tenant primary domain's `/admin/impersonate?token=...`
     * route to consume it.
     */
    public function issueToken(SuperadminUser $superadmin, Tenant $tenant, Request $request): ImpersonationLog
    {
        if (! $tenant->isActive() && ! $tenant->isTrial()) {
            throw new RuntimeException('Cannot impersonate a tenant that is not active or trialing.');
        }

        $primaryDomain = $tenant->domains()->where('is_primary', true)->first()
            ?? $tenant->domains()->orderBy('id')->first();

        if ($primaryDomain === null) {
            throw new RuntimeException('Tenant has no domain to impersonate into.');
        }

        $scheme = $request->getScheme();
        $port = $request->getPort();
        $portSuffix = in_array($port, [80, 443], true) ? '' : ':' . $port;
        $returnUrl = sprintf('%s://%s%s/superadmin/impersonate/return', $scheme, $request->getHost(), $portSuffix);

        return ImpersonationLog::create([
            'superadmin_id' => $superadmin->getKey(),
            'tenant_id' => $tenant->getKey(),
            'ip_address' => $request->ip(),
            'user_agent' => substr((string) $request->userAgent(), 0, 500),
            'token' => Str::random(64),
            'expires_at' => now()->addSeconds(self::TOKEN_TTL_SECONDS),
            'return_url' => $returnUrl,
        ]);
    }

    /**
     * Consume an impersonation token while running inside the tenant context.
     * Returns the resolved AdminUser id (in the tenant DB) on success, or null
     * if no eligible admin can be found.
     */
    public function consumeToken(string $token, Request $request): ?array
    {
        /** @var ImpersonationLog|null $log */
        $log = ImpersonationLog::on('central')
            ->where('token', $token)
            ->whereNull('consumed_at')
            ->first();

        if ($log === null || $log->isExpired()) {
            return null;
        }

        // Resolve target admin user inside the current tenant connection.
        $admin = DB::table('admin_users')
            ->where('is_active', true)
            ->orderBy('id')
            ->first();

        if ($admin === null) {
            return null;
        }

        $log->forceFill([
            'consumed_at' => now(),
            'started_at' => now(),
            'target_admin_user_id' => $admin->id,
            'ip_address' => $request->ip(),
            'user_agent' => substr((string) $request->userAgent(), 0, 500),
        ])->save();

        return [
            'log_id' => $log->id,
            'admin_user_id' => $admin->id,
            'tenant_id' => $log->tenant_id,
            'superadmin_id' => $log->superadmin_id,
        ];
    }

    public function endSession(int $logId): void
    {
        ImpersonationLog::on('central')
            ->whereKey($logId)
            ->whereNull('ended_at')
            ->update(['ended_at' => now()]);
    }
}
