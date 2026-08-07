<?php

namespace App\Events;

use App\Models\MembershipRequest;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

class MembershipRequestStatusChanged
{
    use Dispatchable, SerializesModels;

    public function __construct(
        public MembershipRequest $membershipRequest,
        public string $oldStatus,
        public string $newStatus
    ) {}
}
