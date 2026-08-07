<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Auth;

/**
 * The public "You" page — the destination of the mobile bottom-nav "You" tab.
 *
 * It is a SINGLE page that branches on auth state (no redirect into the
 * /dashboard portal): a signed-in member sees their digital ID card + account
 * summary; a guest sees the same sign-in form as /login, inline on this page.
 */
class PublicYouController extends Controller
{
    public function __invoke(): View
    {
        $user = Auth::guard('web')->user();

        $member = $user?->member()
            ->with([
                'membershipType',
                'currentMembershipTerm',
                'province',
                'profilePhotoFile',
            ])
            ->first();

        return view('public.you', [
            'user' => $user,
            'member' => $member,
        ]);
    }
}
