<?php

namespace App\Services\Modules\Exceptions;

class HasDependentsException extends \RuntimeException
{
    public array $dependents;

    public function __construct(string $moduleKey, array $dependents)
    {
        $this->dependents = $dependents;
        parent::__construct(
            "Cannot uninstall '{$moduleKey}': installed modules depend on it — " . implode(', ', $dependents)
        );
    }
}
