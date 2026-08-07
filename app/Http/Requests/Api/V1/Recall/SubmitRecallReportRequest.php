<?php

namespace App\Http\Requests\Api\V1\Recall;

use Illuminate\Foundation\Http\FormRequest;

class SubmitRecallReportRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    public function rules(): array
    {
        return [
            'recall_notice_id'    => ['nullable', 'integer', 'exists:recall_notices,id'],
            'recall_item_id'      => ['nullable', 'integer', 'exists:recall_items,id'],
            'medicine_id'         => ['nullable', 'integer', 'exists:medicines,id'],
            'pharmacy_name'       => ['required', 'string', 'max:255'],
            'address'             => ['required', 'string', 'max:500'],
            'contact_no'          => ['required', 'string', 'max:50'],
            'email'               => ['required', 'email', 'max:255'],
            'contact_person_name' => ['nullable', 'string', 'max:255'],
            // Auto-filled from item when linked; required only for standalone reports.
            'product_name'        => [$this->filled('recall_notice_id') ? 'nullable' : 'required', 'string', 'max:255'],
            'batch_number'        => [$this->filled('recall_notice_id') ? 'nullable' : 'required', 'string', 'max:100'],
            'received_qty'        => ['required', 'integer', 'min:0'],
            'sold_qty'            => ['required', 'integer', 'min:0'],
            'stock_in_qty'        => ['required', 'integer', 'min:0'],
            'returned_qty'        => ['nullable', 'integer', 'min:0'],
            'vendor'              => ['nullable', 'string', 'max:255'],
            'remarks'             => ['nullable', 'string'],
        ];
    }

    public function withValidator($validator): void
    {
        $validator->after(function ($v) {
            $hasNotice = $this->filled('recall_notice_id');
            $hasItem   = $this->filled('recall_item_id');
            if ($hasNotice !== $hasItem) {
                $v->errors()->add('recall_notice_id', 'recall_notice_id and recall_item_id must both be set or both null.');
            }
        });
    }
}
