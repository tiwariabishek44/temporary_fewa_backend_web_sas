<?php

namespace App\Services\Forms;

use App\Models\Form;
use App\Support\Forms\AnswerRenderer;
use App\Support\Forms\FormSubmissionsQuery;
use Generator;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Task 13 — turns a form's submissions into export rows and streams them as CSV
 * or XLSX.
 *
 * The header row is the field `label_en`s (column order = form field order),
 * then `Phone`, `Member`, `Submitted At`. Each data row is rendered through the
 * SAME AnswerRenderer the admin SubmissionsTable uses, so per-type display logic
 * lives in exactly one place (DRY).
 *
 * Files: a spreadsheet cell can't carry a live signed download link, so file
 * answers render as the original filename(s) via AnswerRenderer::toText() — the
 * admin SubmissionsTable remains the place to click through to the signed file.
 *
 * Streaming: submissions are read with a cursor (constant memory) and the CSV is
 * written straight to php://output; the XLSX is built in memory then streamed
 * (PhpSpreadsheet has no true row-streaming writer, mirroring the existing
 * FinancialReport export).
 */
class FormSubmissionExport
{
    /** Fixed trailing meta columns appended after the dynamic field columns. */
    private const META_HEADERS = ['Phone', 'Member', 'Submitted At'];

    public function __construct(
        private readonly FormSubmissionsQuery $query,
        private readonly AnswerRenderer $renderer,
    ) {}

    /**
     * Yield the header row first, then one flat string[] per submission.
     *
     * @return Generator<int, array<int, string>>
     */
    public function rows(Form $form): Generator
    {
        $fields = $form->fields()->get();

        yield array_merge(
            $fields->map(fn ($field): string => (string) $field->label_en)->all(),
            self::META_HEADERS,
        );

        // cursor() streams at constant memory but does NOT apply eager loads, so
        // the shared builder()'s with('member.user') is dead weight here and
        // walking $submission->member->user would lazy-load 2 queries per row
        // (N+1). FormSubmissionService denormalizes the linked member's name into
        // respondent_name on link, so read that column instead. without() drops
        // the inert eager-load from this cursor path while the shared builder
        // keeps it for the paginated SubmissionsTable (which renders member.user).
        // Fall back to the relation only when respondent_name is null (e.g. legacy
        // rows linked before denormalization) — that path lazy-loads, rare case.
        foreach ($this->query->builder($form)->without('member.user')->cursor() as $submission) {
            $row = [];

            foreach ($fields as $field) {
                $value = $submission->answers[$field->key] ?? null;
                $row[] = $this->renderer->toText($field, $value);
            }

            $row[] = (string) ($submission->respondent_phone ?? '');
            $row[] = (string) ($submission->respondent_name ?? $submission->member?->user?->name ?? '');
            $row[] = $submission->submitted_at?->format('Y-m-d H:i:s') ?? '';

            yield $row;
        }
    }

    public function csvResponse(Form $form, string $filename): StreamedResponse
    {
        $headers = [
            'Content-Type' => 'text/csv; charset=UTF-8',
            'Content-Disposition' => 'attachment; filename="'.$this->safeFilename($filename).'"',
            'Cache-Control' => 'no-cache, no-store, must-revalidate',
        ];

        return new StreamedResponse(function () use ($form): void {
            $out = fopen('php://output', 'w');
            // UTF-8 BOM so spreadsheet apps render Nepali labels/answers correctly.
            fwrite($out, "\xEF\xBB\xBF");

            foreach ($this->rows($form) as $row) {
                // Neutralize CSV formula injection: public-submitted values are
                // untrusted, so a leading =/+/-/@/TAB/CR would execute as a live
                // formula in Excel/Sheets. The XLSX writer is already safe via
                // TYPE_STRING, so this guard is CSV-only.
                fputcsv($out, array_map($this->csvSanitize(...), $row));
            }

            fclose($out);
        }, 200, $headers);
    }

    public function xlsxResponse(Form $form, string $filename): StreamedResponse
    {
        $headers = [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            'Content-Disposition' => 'attachment; filename="'.$this->safeFilename($filename).'"',
            'Cache-Control' => 'no-cache, no-store, must-revalidate',
        ];

        return new StreamedResponse(function () use ($form): void {
            $spreadsheet = new Spreadsheet;
            $sheet = $spreadsheet->getActiveSheet();
            $sheet->setTitle('Submissions');

            $rowIndex = 1;
            foreach ($this->rows($form) as $row) {
                $col = 1;
                foreach ($row as $value) {
                    // Force strings so phone/leading-zero values aren't coerced to numbers.
                    $sheet->setCellValueExplicit([$col, $rowIndex], $value, DataType::TYPE_STRING);
                    $col++;
                }
                $rowIndex++;
            }

            $highestColumn = $sheet->getHighestColumn();
            foreach (range('A', $highestColumn) as $column) {
                $sheet->getColumnDimension($column)->setAutoSize(true);
            }

            $writer = new Xlsx($spreadsheet);
            $writer->save('php://output');
            $spreadsheet->disconnectWorksheets();
        }, 200, $headers);
    }

    /**
     * Prefix a leading TAB to any cell that would otherwise be interpreted as a
     * formula by a spreadsheet app (CSV formula / DDE injection). The TAB keeps
     * the value visually intact while forcing text interpretation. The trigger
     * set includes `|` — a DDE (dynamic data exchange) injection vector in some
     * spreadsheet apps — alongside the classic `= + - @` formula leaders.
     */
    private function csvSanitize(string $value): string
    {
        return ($value !== '' && in_array($value[0], ['=', '+', '-', '@', "\t", "\r", '|'], true))
            ? "\t".$value
            : $value;
    }

    /**
     * Strip anything but [A-Za-z0-9._-] from a download filename so a tenant
     * slug can't break out of the Content-Disposition header (header injection /
     * quote escape).
     */
    private function safeFilename(string $filename): string
    {
        return (string) preg_replace('/[^A-Za-z0-9._-]/', '_', $filename);
    }
}
