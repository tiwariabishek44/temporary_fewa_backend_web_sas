<?php

namespace App\Services\Membership\Import;

use App\Models\AdminUser;
use App\Models\MembershipImportBatch;
use App\Models\MembershipImportRow;
use App\Models\MembershipType;
use App\Services\Membership\AdminOnboardService;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use PhpOffice\PhpSpreadsheet\IOFactory;
use RuntimeException;
use Throwable;

class MemberImportService
{
    public function __construct(
        private readonly AdminOnboardService $onboard
    ) {}

    public function process(MembershipImportBatch $batch): MembershipImportBatch
    {
        $batch->update(['status' => 'processing']);

        try {
            $rows = $this->parseFile($batch);
            $batch->update(['total_rows' => $rows->count()]);

            $success = 0;
            $failed = 0;

            foreach ($rows as $index => $payload) {
                /** @var MembershipImportRow $row */
                $row = $batch->rows()->updateOrCreate(
                    ['row_number' => $index + 1],
                    ['payload' => $payload]
                );

                try {
                    $membershipType = MembershipType::query()
                        ->where('code_numeric', $payload['membership_type_code'])
                        ->firstOrFail();

                    /** @var AdminUser $admin */
                    $admin = $batch->admin;

                    // term_end is not an AdminOnboardService input — it (and
                    // grace_expires_at) are derived from term_start via
                    // MembershipTermResolver, same as the manual admin-add form and
                    // the public applicant path. normaliseRow() drops any term_end
                    // column the sheet might contain (see below) so a stale
                    // template/older export never silently implies otherwise.
                    $member = $this->onboard->onboard(
                        [
                            'name' => $payload['name'],
                            'email' => $payload['email'],
                            'phone' => $payload['phone'],
                        ],
                        $membershipType->id,
                        $payload['term_status'] ?? 'pending',
                        $payload['term_start'] ?? null,
                        [],
                        $admin,
                        fieldValues: [],
                        accountSource: 'admin_import',
                        skipDocuments: true
                    );

                    $member->update(['import_batch_id' => $batch->id]);

                    $row->update([
                        'status' => 'succeeded',
                        'member_id' => $member->id,
                        'errors' => null,
                    ]);
                    $success++;
                } catch (Throwable $exception) {
                    $row->update([
                        'status' => 'failed',
                        'errors' => [
                            'message' => $exception->getMessage(),
                        ],
                    ]);
                    $failed++;
                }
            }

            $batch->update([
                'success_count' => $success,
                'failure_count' => $failed,
                'status' => $failed > 0 && $success === 0 ? 'failed' : 'completed',
                'processed_at' => now(),
            ]);
        } catch (Throwable $exception) {
            // A batch-level failure (unreadable/missing file, unsupported type,
            // corrupt spreadsheet) throws from parseFile() OUTSIDE the per-row
            // try/catch above and previously left the batch pinned at
            // 'processing' forever. Record the error on the batch so it surfaces
            // in the admin UI, then rethrow so the queued job is marked failed
            // too. Per-row failures never reach here — they're handled inline.
            $batch->update([
                'status' => 'failed',
                'error_report' => ['message' => $exception->getMessage()],
                'processed_at' => now(),
            ]);

            throw $exception;
        }

        return $batch->fresh(['rows']);
    }

    private function parseFile(MembershipImportBatch $batch): Collection
    {
        $disk = $batch->stored_disk;
        $path = $batch->stored_path;

        if (! Storage::disk($disk)->exists($path)) {
            throw new RuntimeException(__('Import source file not found.'));
        }

        $extension = Str::lower(pathinfo($batch->source_filename, PATHINFO_EXTENSION));

        if ($extension === 'csv') {
            return $this->parseCsv(Storage::disk($disk)->path($path));
        }

        if (in_array($extension, ['xlsx', 'xls'], true)) {
            return $this->parseSpreadsheet(Storage::disk($disk)->path($path));
        }

        throw new RuntimeException(__('Unsupported file type: :ext', ['ext' => $extension]));
    }

    private function parseCsv(string $absolutePath): Collection
    {
        $handle = fopen($absolutePath, 'rb');

        if (! $handle) {
            throw new RuntimeException(__('Unable to open CSV file.'));
        }

        $headers = null;
        $rows = collect();

        while (($data = fgetcsv($handle, 1000, ',')) !== false) {
            if ($headers === null) {
                $headers = array_map(fn ($header) => Str::snake(trim((string) $header)), $data);

                continue;
            }

            if ($this->rowIsEmpty($data)) {
                continue;
            }

            $row = [];

            foreach ($headers as $index => $header) {
                $row[$header] = $data[$index] ?? null;
            }

            $rows->push($this->normaliseRow($row));
        }

        fclose($handle);

        return $rows;
    }

    private function parseSpreadsheet(string $absolutePath): Collection
    {
        $reader = IOFactory::createReaderForFile($absolutePath);
        $spreadsheet = $reader->load($absolutePath);
        $sheet = $spreadsheet->getActiveSheet();
        $rows = collect();

        $headers = [];

        foreach ($sheet->getRowIterator() as $rowIndex => $row) {
            $cellIterator = $row->getCellIterator();
            $cellIterator->setIterateOnlyExistingCells(false);

            $values = [];

            foreach ($cellIterator as $cell) {
                $values[] = $cell?->getValue();
            }

            if ($rowIndex === 1) {
                $headers = array_map(fn ($header) => Str::snake(trim((string) $header)), $values);

                continue;
            }

            if ($this->rowIsEmpty($values)) {
                continue;
            }

            $rowData = [];
            foreach ($headers as $index => $header) {
                $rowData[$header] = $values[$index] ?? null;
            }

            $rows->push($this->normaliseRow($rowData));
        }

        return $rows;
    }

    private function rowIsEmpty(array $values): bool
    {
        return collect($values)
            ->filter(fn ($value) => trim((string) $value) !== '')
            ->isEmpty();
    }

    /**
     * @return array<string, mixed>
     */
    private function normaliseRow(array $row): array
    {
        return [
            'name' => trim((string) ($row['name'] ?? '')),
            'email' => trim((string) ($row['email'] ?? '')),
            'phone' => trim((string) ($row['phone'] ?? '')),
            'membership_type_code' => trim((string) ($row['membership_type_code'] ?? '')),
            'term_status' => Str::lower(trim((string) ($row['term_status'] ?? 'pending'))),
            'term_start' => $row['term_start'] ?? null,
            // term_end is intentionally NOT carried over — AdminOnboardService
            // derives it from term_start via MembershipTermResolver. A sheet
            // with a leftover/legacy term_end column (older export, hand-edited
            // file) is silently dropped here rather than reaching onboard()
            // and implying the value still does something.
        ];
    }
}
