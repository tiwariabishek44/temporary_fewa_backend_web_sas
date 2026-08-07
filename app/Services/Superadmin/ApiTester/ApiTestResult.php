<?php

namespace App\Services\Superadmin\ApiTester;

use App\Models\ApiEndpointRun;

final readonly class ApiTestResult
{
    /**
     * @param  array<string, string>  $headers
     */
    public function __construct(
        public ApiEndpointRun $run,
        public int $status,
        public int $durationMs,
        public array $headers,
        public string $body,
        public ?string $error,
    ) {
    }
}
