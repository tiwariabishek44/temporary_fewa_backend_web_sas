<?php

namespace App\Http\Controllers\Api\V1\Loans;

use App\Http\Controllers\Controller;
use App\Http\Resources\Api\V1\Loans\LoanInstallmentResource;
use App\Http\Resources\Api\V1\Loans\LoanPaymentResource;
use App\Http\Resources\Api\V1\Loans\LoanResource;
use App\Models\Loan;
use App\Support\Api\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class LoanController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $user = auth('sanctum')->user();
        $member = $user?->member;

        if (! $member) {
            return ApiResponse::paginated(['items' => []]);
        }

        // Clamp the caller-supplied page size to the house range.
        $pageSize = max(5, min((int) $request->integer('page_size', 20), 50));

        // Cursor pagination per the list envelope contract (data.items +
        // meta.cursors). Order by id as a stable tiebreaker so the cursor is
        // deterministic when several loans share a created_at.
        $page = $member->loans()
            ->with('repaymentFrequency')
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->cursorPaginate($pageSize);

        return ApiResponse::paginated(
            ['items' => LoanResource::collection($page)->resolve()],
            $page
        );
    }

    public function show(Loan $loan): JsonResponse
    {
        $user = auth('sanctum')->user();
        $member = $user?->member;

        if (! $member || $loan->member_id !== $member->id) {
            return ApiResponse::error('FORBIDDEN', 'You do not have access to this loan.', [], 403);
        }

        $loan->load([
            'repaymentFrequency',
            'installments' => fn ($q) => $q->orderBy('installment_number'),
            'payments' => fn ($q) => $q->orderByDesc('payment_date'),
        ]);

        return ApiResponse::success([
            'loan' => (new LoanResource($loan))->resolve(),
            'installments' => LoanInstallmentResource::collection($loan->installments)->resolve(),
            'next_installment' => $loan->nextInstallment()
                ? (new LoanInstallmentResource($loan->nextInstallment()))->resolve()
                : null,
            'payments' => LoanPaymentResource::collection($loan->payments)->resolve(),
        ]);
    }
}
