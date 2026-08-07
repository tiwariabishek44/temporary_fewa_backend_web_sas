<?php

namespace App\Http\Controllers\Api\V1\Loans;

use App\Http\Controllers\Controller;
use App\Http\Resources\Api\V1\Loans\LoanPaymentResource;
use App\Models\Loan;
use App\Support\Api\ApiResponse;
use Illuminate\Http\JsonResponse;

class LoanPaymentController extends Controller
{
    public function index(Loan $loan): JsonResponse
    {
        $user = auth('sanctum')->user();
        $member = $user?->member;

        if (! $member || $loan->member_id !== $member->id) {
            return ApiResponse::error('FORBIDDEN', 'You do not have access to this loan.', [], 403);
        }

        $payments = $loan->payments()
            ->orderByDesc('payment_date')
            ->get();

        return ApiResponse::success([
            'items' => LoanPaymentResource::collection($payments)->resolve(),
        ]);
    }
}
