<?php

namespace App\Support\Tenancy;

use RuntimeException;

class TenantSecretFile
{
    public static function materialize(string $key): string
    {
        $tenant = tenant();
        if ($tenant === null) {
            throw new RuntimeException('TenantSecretFile::materialize requires an initialized tenant.');
        }

        $value = $tenant->getSecret($key);
        if ($value === null) {
            throw new RuntimeException("Tenant {$tenant->id} has no secret '{$key}'.");
        }

        $cached = storage_path("app/tenant_runtime/{$tenant->id}/" . md5($key) . '.bin');

        $tenantTs = $tenant->updated_at?->timestamp ?? 0;
        $needsWrite = ! file_exists($cached) || filemtime($cached) < $tenantTs;

        if ($needsWrite) {
            $dir = dirname($cached);
            if (! is_dir($dir)) {
                mkdir($dir, 0700, true);
            }
            file_put_contents($cached, $value);
            chmod($cached, 0600);
        }

        return $cached;
    }

    public static function clearStale(int $maxAgeMinutes = 1440): int
    {
        $root = storage_path('app/tenant_runtime');
        if (! is_dir($root)) {
            return 0;
        }

        $threshold = time() - ($maxAgeMinutes * 60);
        $deleted = 0;

        $rii = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($root, \RecursiveDirectoryIterator::SKIP_DOTS), \RecursiveIteratorIterator::CHILD_FIRST);
        foreach ($rii as $f) {
            if ($f->isFile() && $f->getMTime() < $threshold) {
                @unlink($f->getPathname());
                $deleted++;
            }
        }

        return $deleted;
    }
}
