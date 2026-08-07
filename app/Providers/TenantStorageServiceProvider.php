<?php

namespace App\Providers;

use App\Observers\TenantStorageObserver;
use Illuminate\Filesystem\FilesystemAdapter;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\ServiceProvider;

class TenantStorageServiceProvider extends ServiceProvider
{
    public function boot(TenantStorageObserver $observer): void
    {
        FilesystemAdapter::macro('putTracked', function (string $path, mixed $contents, mixed $options = []) use ($observer) {
            /** @var \Illuminate\Filesystem\FilesystemAdapter $this */
            $bytes = match (true) {
                is_string($contents)              => strlen($contents),
                is_resource($contents)            => (int) (fstat($contents)['size'] ?? 0),
                $contents instanceof UploadedFile => $contents->getSize() ?? 0,
                default                           => 0,
            };
            $previousBytes = $this->exists($path) ? $this->size($path) : null;

            // Throws StorageQuotaExceeded BEFORE writing if the new bytes would exceed the limit.
            $observer->recordPut('?', $path, $bytes, $previousBytes);

            return $this->put($path, $contents, $options);
        });

        FilesystemAdapter::macro('deleteTracked', function (string|array $paths) use ($observer) {
            /** @var \Illuminate\Filesystem\FilesystemAdapter $this */
            $paths = (array) $paths;
            $totalBytes = 0;
            $existingPaths = [];
            foreach ($paths as $p) {
                if ($this->exists($p)) {
                    $totalBytes += $this->size($p);
                    $existingPaths[] = $p;
                }
            }
            $result = $this->delete($paths);
            // Only credit back bytes for files that actually existed AND the delete reported success.
            if ($result && $totalBytes > 0) {
                $observer->recordDelete($totalBytes);
            }
            return $result;
        });
    }
}
