<?php

namespace App\Http\Controllers\Api\V1\Loans;

use App\Http\Controllers\Controller;
use App\Http\Resources\Api\V1\Loans\LoanInstallmentResource;
use App\Models\Loan;
use App\Support\Api\ApiResponse;
use Illuminate\Http\JsonResponse;

class LoanInstallmentController extends Controller
{
    public function index(Loan $loan): JsonResponse
    {
        $user = auth('sanctum')->user();
        $member = $user?->member;

        if (! $member || $loan->member_id !== $member->id) {
            return ApiResponse::error('FORBIDDEN', 'You do not have access to this loan.', [], 403);
        }

        $installments = $loan->installments()
            ->orderBy('installment_number')
            ->get();

        return ApiResponse::success([
            'items' => LoanInstallmentResource::collection($installments)->resolve(),
        ]);
    }
}
