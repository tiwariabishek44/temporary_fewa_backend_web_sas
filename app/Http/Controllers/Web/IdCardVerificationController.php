<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Models\IdCardIssue;
use Illuminate\Contracts\View\View;

class IdCardVerificationController extends Controller
{
    public function show(string $serial): View
    {
        $issue = IdCardIssue::query()
            ->where('serial', $serial)
            ->where('status', IdCardIssue::STATUS_GENERATED)
            ->first();

        // A serial maps to exactly one issue (serial is unique). The row can be
        // rendered-but-no-longer-valid, and those states must NOT read as "valid" —
        // a revoked card whose physical copy is scanned has to say so, otherwise
        // "revoke it instead of deleting" (which the admin delete-guards steer toward)
        // would be a no-op against a forged/stolen card.
        $state = match (true) {
            $issue === null => 'not_found',
            $issue->isRevoked() => 'revoked',
            $issue->isSuperseded() => 'superseded',
            $issue->isExpired() => 'expired',
            default => 'valid',
        };

        return view('public.id-card-verify', [
            'issue' => $issue,
            'serial' => $serial,
            'state' => $state,
        ]);
    }
}
