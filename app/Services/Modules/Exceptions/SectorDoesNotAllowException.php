<?php

namespace App\Services\Modules\Exceptions;

class SectorDoesNotAllowException extends \RuntimeException
{
    public string $moduleKey;
    public ?string $sectorKey;

    public function __construct(string $moduleKey, ?string $sectorKey)
    {
        $this->moduleKey = $moduleKey;
        $this->sectorKey = $sectorKey;
        $where = $sectorKey ? "sector '{$sectorKey}'" : 'this tenant';
        parent::__construct(
            "Cannot install '{$moduleKey}': not available for {$where}."
        );
    }
}
