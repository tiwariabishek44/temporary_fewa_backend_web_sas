<?php

namespace App\Services\Availability;

use App\Models\AvailabilityNetwork;
use App\Models\AvailabilitySubmission;
use Generator;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Phase 5 Task 2 — streams a CSV of a network's APPROVED providers for the
 * admin reports page. Mirrors App\Services\Forms\FormSubmissionExport's CSV
 * shape (UTF-8 BOM, csvSanitize formula-injection guard, safeFilename) but
 * reads AvailabilitySubmission rows scoped to one network instead of a
 * form's submissions.
 *
 * Column order: Business, District, Available?, then each network field's
 * label_en (in field sort_order). The brief's minimal spec only named
 * District + Available? + custom fields, but Business leads so the export
 * is useful standalone (a provider list without names is not actionable).
 *
 * Only status='approved' rows are included — pending/rejected submissions
 * belong to the moderation queue (AvailabilitySubmissionsPage), never here.
 */
class AvailabilityExport
{
    /**
     * Yield the header row first, then one flat string[] per approved
     * submission, ordered by business_name.
     *
     * @return Generator<int, array<int, string>>
     */
    public function rows(AvailabilityNetwork $network): Generator
    {
        $fields = $network->fields()->orderBy('sort_order')->get();

        yield array_merge(
            ['Business', 'District', 'Available?'],
            $fields->map(fn ($field): string => (string) $field->label_en)->all(),
        );

        // cursor() streams at constant memory regardless of how many
        // providers a network accumulates; with('district') avoids an N+1
        // on district_id -> districts.name_en per row.
        foreach (
            AvailabilitySubmission::where('network_id', $network->id)
                ->where('status', 'approved')
                ->with('district')
                ->orderBy('business_name')
                ->cursor() as $submission
        ) {
            $row = [
                (string) ($submission->business_name ?? ''),
                (string) ($submission->district?->name_en ?? ''),
                $submission->is_available ? 'Yes' : 'No',
            ];

            foreach ($fields as $field) {
                $row[] = $this->stringifyCustomField($submission->custom_fields[$field->key] ?? null);
            }

            yield $row;
        }
    }

    public function csvResponse(AvailabilityNetwork $network, string $filename): StreamedResponse
    {
        $headers = [
            'Content-Type' => 'text/csv; charset=UTF-8',
            'Content-Disposition' => 'attachment; filename="'.$this->safeFilename($filename).'"',
            'Cache-Control' => 'no-cache, no-store, must-revalidate',
        ];

        return new StreamedResponse(function () use ($network): void {
            $out = fopen('php://output', 'w');
            // UTF-8 BOM so spreadsheet apps render Nepali business/field
            // labels correctly.
            fwrite($out, "\xEF\xBB\xBF");

            foreach ($this->rows($network) as $row) {
                // Neutralize CSV formula injection: business_name and custom
                // field answers are public-submitted (untrusted), so a
                // leading =/+/-/@/TAB/CR/| would execute as a live formula in
                // Excel/Sheets. See FormSubmissionExport::csvSanitize.
                // Explicit empty-string escape: RFC-4180-correct (pure
                // enclosure-doubling, what Excel/Sheets expect) and silences
                // PHP 8.4's E_DEPRECATED for the omitted $escape argument.
                fputcsv($out, array_map($this->csvSanitize(...), $row), ',', '"', '');
            }

            fclose($out);
        }, 200, $headers);
    }

    /**
     * Custom field answers are stored as loosely-typed JSON — coerce
     * booleans/arrays into a readable CSV cell rather than PHP's raw
     * "1"/"[...]" stringification.
     */
    private function stringifyCustomField(mixed $value): string
    {
        if ($value === null) {
            return '';
        }

        if (is_bool($value)) {
            return $value ? 'Yes' : 'No';
        }

        if (is_array($value)) {
            return implode(', ', array_map(
                fn ($item): string => is_bool($item) ? ($item ? 'Yes' : 'No') : (string) $item,
                $value,
            ));
        }

        return (string) $value;
    }

    /**
     * Prefix a leading TAB to any cell that would otherwise be interpreted as
     * a formula by a spreadsheet app (CSV formula / DDE injection). Copied
     * from FormSubmissionExport::csvSanitize to keep the guard identical.
     */
    private function csvSanitize(string $value): string
    {
        return ($value !== '' && in_array($value[0], ['=', '+', '-', '@', "\t", "\r", '|'], true))
            ? "\t".$value
            : $value;
    }

    /**
     * Strip anything but [A-Za-z0-9._-] from a download filename so a
     * network slug can't break out of the Content-Disposition header.
     */
    private function safeFilename(string $filename): string
    {
        return (string) preg_replace('/[^A-Za-z0-9._-]/', '_', $filename);
    }
}
