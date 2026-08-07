<?php

namespace App\Events;

use App\Models\MemberDocument;
use App\Models\MembershipRequestDocument;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

class DocumentReviewed
{
    use Dispatchable, SerializesModels;

    public function __construct(
        public MemberDocument|MembershipRequestDocument $document,
        public string $oldStatus,
        public string $newStatus
    ) {}
}
