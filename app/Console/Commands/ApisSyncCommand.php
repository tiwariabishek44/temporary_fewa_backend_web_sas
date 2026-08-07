<?php

namespace App\Console\Commands;

use App\Models\ApiEndpoint;
use App\Services\Superadmin\ApiTester\RouteIntrospector;
use Illuminate\Console\Command;
use Illuminate\Routing\Route as RouteObject;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;

class ApisSyncCommand extends Command
{
    protected $signature = 'apis:sync
        {--prune-orphans : Hard-delete rows orphaned more than 90 days}
        {--dry-run : Print actions without writing}';

    protected $description = 'Discover tenant API routes and upsert into api_endpoints registry';

    public function handle(RouteIntrospector $introspector): int
    {
        $seen = [];
        $created = 0;
        $updated = 0;

        foreach (Route::getRoutes() as $route) {
            if (! $this->isTenantApiRoute($route)) {
                continue;
            }

            $row = $introspector->describe($route);
            $key = $row['method'].'|'.$row['uri'];
            $seen[] = $key;

            if ($this->option('dry-run')) {
                $this->line('Would upsert: '.$key);

                continue;
            }

            $existing = ApiEndpoint::where('method', $row['method'])
                ->where('uri', $row['uri'])
                ->first();

            $payload = array_merge($row, [
                'is_orphaned' => false,
                'last_synced_at' => now(),
            ]);

            if ($existing) {
                // Preserve any human-authored description on update by stripping
                // it from the payload (not present in introspector output anyway,
                // but defensive).
                unset($payload['description']);
                $existing->update($payload);
                $updated++;
            } else {
                ApiEndpoint::create($payload);
                $created++;
            }
        }

        $orphaned = 0;
        if (! $this->option('dry-run')) {
            $orphaned = ApiEndpoint::whereNotIn(
                DB::raw("CONCAT(method,'|',uri)"),
                $seen ?: ['__none__']
            )
                ->where('is_orphaned', false)
                ->update(['is_orphaned' => true]);

            if ($this->option('prune-orphans')) {
                $pruned = ApiEndpoint::where('is_orphaned', true)
                    ->where('updated_at', '<', now()->subDays(90))
                    ->delete();
                $this->info("Pruned: {$pruned}");
            }
        }

        $this->info("Synced. Created: {$created} Updated: {$updated} Newly orphaned: {$orphaned}");

        return self::SUCCESS;
    }

    /**
     * `api/v2/` is matched alongside `api/v1/`: no tenant API route actually
     * uses the `tenant-api.` NAME prefix, so discovery relies entirely on the
     * URI prefix. Without this the v2 auth routes would be silently invisible to
     * the superadmin API tester — and the API-tester registration rule
     * (AGENTS.md) is non-negotiable for every /api/* tenant route, not just v1.
     */
    private function isTenantApiRoute(RouteObject $route): bool
    {
        $name = (string) $route->getName();
        $uri = $route->uri();

        return str_starts_with($name, 'tenant-api.')
            || str_starts_with($uri, 'api/v1/')
            || str_starts_with($uri, 'api/v2/');
    }
}
