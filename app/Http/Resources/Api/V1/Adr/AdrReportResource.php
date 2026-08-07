<?php

namespace App\Http\Resources\Api\V1\Adr;

use App\Models\AdrReport;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin AdrReport */
class AdrReportResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $statusLabel = collect(config('adr.enums.report_status'))->firstWhere('value', $this->status)['label'] ?? $this->status;
        $genderLabel = collect(config('adr.enums.gender'))->firstWhere('value', $this->patient_gender)['label'] ?? $this->patient_gender;
        $routeLabel = $this->drug_route
            ? (collect(config('adr.enums.route_of_administration'))->firstWhere('value', $this->drug_route)['label'] ?? $this->drug_route)
            : null;
        $seriousnessLabel = collect(config('adr.enums.seriousness'))->firstWhere('value', $this->seriousness)['label'] ?? $this->seriousness;
        $outcomeLabel = $this->outcome
            ? (collect(config('adr.enums.outcome'))->firstWhere('value', $this->outcome)['label'] ?? $this->outcome)
            : null;

        // T10-001: mobile expects a top-level numeric `id` for use as a primary
        // key alongside the human-readable `tracking_id`.
        // T10-001: mobile derives the unread-badge from `has_unread_feedback`
        // on the detail response. The controller already loads `feedback` with
        // its `read_at` timestamps, so we compute the boolean from the loaded
        // collection (no extra query). Fallback to a query when not loaded.
        $hasUnreadFeedback = $this->relationLoaded('feedback')
            ? $this->feedback->whereNull('read_at')->isNotEmpty()
            : $this->feedback()->whereNull('read_at')->exists();

        return [
            'id' => $this->id,
            'tracking_id' => $this->tracking_id,
            'status' => $this->status,
            'status_label' => $statusLabel,
            'has_unread_feedback' => $hasUnreadFeedback,
            'submitted_at' => $this->submitted_at?->toIso8601String(),
            'reviewed_at' => $this->reviewed_at?->toIso8601String(),

            'patient' => [
                'initials' => $this->patient_initials,
                'age' => $this->patient_age,
                'gender' => $this->patient_gender,
                'gender_label' => $genderLabel,
                'weight_kg' => $this->patient_weight_kg ? (float) $this->patient_weight_kg : null,
            ],
            'drug' => [
                'name' => $this->drug_name,
                'strength_dose' => $this->drug_strength_dose,
                'route' => $this->drug_route,
                'route_label' => $routeLabel,
                'therapy_from' => optional($this->therapy_from)->format('Y-m-d'),
                'therapy_to' => optional($this->therapy_to)->format('Y-m-d'),
            ],
            'reaction' => [
                'description' => $this->reaction_description,
                'onset_date' => optional($this->reaction_onset_date)->format('Y-m-d'),
                'seriousness' => $this->seriousness,
                'seriousness_label' => $seriousnessLabel,
                'outcome' => $this->outcome,
                'outcome_label' => $outcomeLabel,
            ],
            'additional' => [
                'other_medicines' => $this->other_medicines,
                'medical_history' => $this->medical_history,
                'other_comments' => $this->other_comments,
            ],
            'pharmacy' => [
                // T10-001: mobile's `AdrPharmacy.memberId` is the reporting
                // member's ID (used to render the reporter in the detail view).
                'member_id' => $this->member_id,
                'name' => $this->pharmacy_name_snapshot,
                'dda_license_no' => $this->dda_license_snapshot,
            ],
            'attachments' => $this->whenLoaded('attachments', function () {
                return $this->attachments->map(fn ($a) => [
                    'id' => $a->id,
                    'original_name' => $a->original_name,
                    'mime_type' => $a->mime_type,
                    'size_bytes' => $a->size_bytes,
                    'download_url' => route('api.v1.adr.attachment', [
                        'trackingId' => $this->tracking_id,
                        'attachment' => $a->id,
                    ]),
                ]);
            }, []),
            'feedback' => $this->whenLoaded('feedback', function () {
                return $this->feedback->map(function ($f) {
                    $adminName = $f->adminUser?->name ?? 'Admin';

                    return [
                        'id' => $f->id,
                        'message' => $f->message,
                        'sent_at' => $f->created_at->toIso8601String(),
                        // T10-001: mobile expects `read_at` (nullable) to show
                        // per-message read state in the conversation view.
                        'read_at' => $f->read_at?->toIso8601String(),
                        // T10-002: mobile parses `sender` for the display name.
                        // Keep `from_admin_name` for backward compatibility so
                        // older app builds don't regress; deprecate later.
                        'sender' => $adminName,
                        'from_admin_name' => $adminName,
                    ];
                });
            }, []),
        ];
    }
}
