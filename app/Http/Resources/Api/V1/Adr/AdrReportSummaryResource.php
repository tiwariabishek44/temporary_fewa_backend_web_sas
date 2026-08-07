<?php

namespace App\Http\Resources\Api\V1\Adr;

use App\Models\AdrReport;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin AdrReport */
class AdrReportSummaryResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $statusLabel = collect(config('adr.enums.report_status'))->firstWhere('value', $this->status)['label'] ?? $this->status;

        return [
            'tracking_id' => $this->tracking_id,
            'status' => $this->status,
            'status_label' => $statusLabel,
            'submitted_at' => $this->submitted_at?->toIso8601String(),
            'patient_initials' => $this->patient_initials,
            'patient_age' => $this->patient_age,
            'patient_gender' => $this->patient_gender,
            'drug_name' => $this->drug_name,
            'seriousness' => $this->seriousness,
            'has_unread_feedback' => (bool) ($this->unread_feedback_count ?? 0),
        ];
    }
}
