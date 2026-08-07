<?php

namespace App\Http\Resources\Api\V1\Loans;

use Illuminate\Http\Resources\Json\JsonResource;

class LoanPaymentResource extends JsonResource
{
    public function toArray($request): array
    {
        return [
            'id' => $this->id,
            'amount' => $this->amount,
            'payment_date' => $this->payment_date?->toDateString(),
            'payment_method' => $this->payment_method,
            'receipt_number' => $this->receipt_number,
            'reference_number' => $this->reference_number,
            'notes' => $this->notes,
        ];
    }
}
