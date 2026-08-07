<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Models\Member;
use Illuminate\Contracts\View\View;

class MemberVerificationController extends Controller
{
    public function show(string $identifier): View
    {
        $member = Member::query()
            ->with(['user', 'membershipType', 'currentMembershipTerm'])
            ->where('member_code', $identifier)
            ->orWhere('id', is_numeric($identifier) ? (int) $identifier : 0)
            ->first();

        return view('public.member-verify', [
            'member' => $member,
            'identifier' => $identifier,
        ]);
    }
}
