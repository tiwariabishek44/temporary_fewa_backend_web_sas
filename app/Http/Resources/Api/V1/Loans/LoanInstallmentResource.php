<?php

namespace App\Http\Resources\Api\V1\Loans;

use Illuminate\Http\Resources\Json\JsonResource;

class LoanInstallmentResource extends JsonResource
{
    public function toArray($request): array
    {
        return [
            'id' => $this->id,
            'installment_number' => $this->installment_number,
            'due_date' => $this->due_date?->toDateString(),
            'opening_balance' => $this->opening_balance,
            'installment_amount' => $this->installment_amount,
            'principal_amount' => $this->principal_amount,
            'interest_amount' => $this->interest_amount,
            'paid_amount' => $this->paid_amount,
            'remaining_amount' => $this->remaining_amount,
            'closing_balance' => $this->closing_balance,
            'status' => $this->status,
            'paid_at' => $this->paid_at?->toIso8601String(),
        ];
    }
}
