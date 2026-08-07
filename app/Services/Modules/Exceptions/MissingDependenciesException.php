<?php

namespace App\Services\Modules\Exceptions;

class MissingDependenciesException extends \RuntimeException
{
    public array $missing;

    public function __construct(string $moduleKey, array $missing)
    {
        $this->missing = $missing;
        parent::__construct(
            "Cannot install '{$moduleKey}': missing dependencies — " . implode(', ', $missing)
        );
    }
}
