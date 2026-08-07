<?php

namespace App\Exceptions;

use RuntimeException;

class StorageQuotaExceeded extends RuntimeException
{
    public function __construct(
        public readonly string $tenantId,
        public readonly int $usedBytes,
        public readonly int $limitBytes,
    ) {
        parent::__construct(sprintf(
            'Tenant %s exceeded storage quota (%d / %d bytes).',
            $tenantId, $usedBytes, $limitBytes,
        ));
    }
}
