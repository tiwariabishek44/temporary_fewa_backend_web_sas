<?php

namespace App\Services\Adr;

use Illuminate\Database\Eloquent\Builder;
use Symfony\Component\HttpFoundation\StreamedResponse;

class AdrExportService
{
    /**
     * Stream a CSV of ADR reports matching the given query.
     *
     * Uses chunked iteration so memory stays constant regardless of result count.
     * An empty result set produces a valid CSV with only the header row.
     */
    public function csvStream(Builder $query, string $filename): StreamedResponse
    {
        $headers = [
            'Content-Type' => 'text/csv; charset=UTF-8',
            'Content-Disposition' => 'attachment; filename="'.$filename.'"',
            'Cache-Control' => 'no-cache, no-store, must-revalidate',
        ];

        return new StreamedResponse(function () use ($query): void {
            $out = fopen('php://output', 'w');

            fputcsv($out, [
                'Tracking ID', 'Status', 'Submitted At', 'Pharmacy', 'DDA License',
                'Patient Initials', 'Patient Age', 'Patient Gender', 'Patient Weight (kg)',
                'Drug Name', 'Strength/Dose', 'Route', 'Therapy From', 'Therapy To',
                'Reaction', 'Onset Date', 'Seriousness', 'Outcome',
                'Other Medicines', 'Medical History', 'Other Comments',
            ]);

            $query->orderByDesc('submitted_at')->chunk(500, function ($rows) use ($out): void {
                foreach ($rows as $r) {
                    fputcsv($out, [
                        $r->tracking_id,
                        $r->status,
                        $r->submitted_at?->format('Y-m-d H:i:s'),
                        $r->pharmacy_name_snapshot,
                        $r->dda_license_snapshot,
                        $r->patient_initials,
                        $r->patient_age,
                        $r->patient_gender,
                        $r->patient_weight_kg,
                        $r->drug_name,
                        $r->drug_strength_dose,
                        $r->drug_route,
                        $r->therapy_from?->format('Y-m-d'),
                        $r->therapy_to?->format('Y-m-d'),
                        $r->reaction_description,
                        $r->reaction_onset_date?->format('Y-m-d'),
                        $r->seriousness,
                        $r->outcome,
                        $r->other_medicines,
                        $r->medical_history,
                        $r->other_comments,
                    ]);
                }
            });

            fclose($out);
        }, 200, $headers);
    }
}
