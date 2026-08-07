<?php

namespace App\Observers;

use App\Models\DocumentType;
use App\Models\MembershipType;
use App\Support\Cache\TenantCache;

class DocumentTypeCacheObserver
{
    public function saved(DocumentType $documentType): void
    {
        $this->flush();
    }

    public function deleted(DocumentType $documentType): void
    {
        $this->flush();
    }

    private function flush(): void
    {
        MembershipType::query()->pluck('id')->each(function (int $typeId): void {
            TenantCache::forget("doc_requirements:{$typeId}");
        });
    }
}
