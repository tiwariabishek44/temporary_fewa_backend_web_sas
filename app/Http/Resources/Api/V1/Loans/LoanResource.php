<?php

namespace App\Http\Resources\Api\V1\Loans;

use Illuminate\Http\Resources\Json\JsonResource;

class LoanResource extends JsonResource
{
    public function toArray($request): array
    {
        $next = $this->nextInstallment();

        return [
            'id' => $this->id,
            'loan_number' => $this->loan_number,
            'principal_amount' => $this->principal_amount,
            'annual_interest_rate' => $this->annual_interest_rate,
            'duration_months' => $this->duration_months,
            'installment_amount' => $this->installment_amount,
            'total_interest_amount' => $this->total_interest_amount,
            'total_payable_amount' => $this->total_payable_amount,
            'total_paid_amount' => $this->total_paid_amount,
            'outstanding_balance' => $this->outstanding_balance,
            'disbursement_date' => $this->disbursement_date?->toDateString(),
            'first_due_date' => $this->first_due_date?->toDateString(),
            'last_due_date' => $this->last_due_date?->toDateString(),
            'purpose' => $this->purpose,
            'status' => $this->status,
            'next_due_date' => $next?->due_date?->toDateString(),
            'next_installment_amount' => $next?->remaining_amount,
            'completed_at' => $this->completed_at?->toIso8601String(),
            'repayment_frequency' => [
                'name' => $this->whenLoaded('repaymentFrequency', fn () => $this->repaymentFrequency?->name),
                'interval_unit' => $this->interval_unit,
                'interval_count' => $this->interval_count !== null ? (int) $this->interval_count : null,
            ],
        ];
    }
}
