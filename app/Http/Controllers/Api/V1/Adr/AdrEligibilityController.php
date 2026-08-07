<?php

namespace App\Http\Controllers\Api\V1\Adr;

use App\Http\Controllers\Controller;
use App\Models\Member;
use App\Services\Adr\PharmacyEligibilityService;
use App\Support\Api\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class AdrEligibilityController extends Controller
{
    public function __invoke(Request $request, PharmacyEligibilityService $service): JsonResponse
    {
        $member = $this->resolveMember($request);

        if ($member === null) {
            return ApiResponse::error('NOT_A_MEMBER', 'Logged-in user is not a member.', [], 403);
        }

        return ApiResponse::success($service->check($member));
    }

    private function resolveMember(Request $request): ?Member
    {
        $user = $request->user();

        return $user ? Member::where('user_id', $user->id)->first() : null;
    }
}
