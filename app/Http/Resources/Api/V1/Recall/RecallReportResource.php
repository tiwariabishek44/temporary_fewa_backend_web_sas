<?php

namespace App\Http\Resources\Api\V1\Recall;

use Illuminate\Http\Resources\Json\JsonResource;

class RecallReportResource extends JsonResource
{
    public function toArray($request): array
    {
        return [
            'id'                  => $this->id,
            'recall_notice_id'    => $this->recall_notice_id,
            'recall_item_id'      => $this->recall_item_id,
            'pharmacy_name'       => $this->pharmacy_name,
            'address'             => $this->address,
            'contact_no'          => $this->contact_no,
            'email'               => $this->email,
            'contact_person_name' => $this->contact_person_name,
            'product_name'        => $this->product_name,
            'batch_number'        => $this->batch_number,
            'received_qty'        => $this->received_qty,
            'sold_qty'            => $this->sold_qty,
            'stock_in_qty'        => $this->stock_in_qty,
            'returned_qty'        => $this->returned_qty,
            'vendor'              => $this->vendor,
            'remarks'             => $this->remarks,
            'submitted_at'        => $this->submitted_at->toIso8601String(),
        ];
    }
}
