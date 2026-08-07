<?php

namespace App\Livewire\Admin\Membership;

use App\Jobs\Membership\ProcessImportBatch;
use App\Models\MembershipImportBatch;
use App\Support\Permissions\PermissionHelper;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Response;
use Livewire\Attributes\On;
use Livewire\Component;
use Livewire\WithFileUploads;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;

class MemberImport extends Component
{
    use WithFileUploads;

    public $importFile;

    public ?string $statusMessage = null;

    public ?int $lastBatchId = null;

    #[On('openImportModal')]
    public function resetForm(): void
    {
        $this->reset([
            'importFile',
            'statusMessage',
            'lastBatchId',
        ]);
    }

    public function mount(): void
    {
        abort_unless(PermissionHelper::adminCan(auth('admin')->user(), 'membership.members.manage'), 403);
    }

    public function downloadSample(string $format)
    {
        if ($format === 'csv') {
            return Response::streamDownload(function (): void {
                $handle = fopen('php://output', 'w');
                foreach ($this->sampleRows() as $row) {
                    fputcsv($handle, $row);
                }
                fclose($handle);
            }, 'membership-import-sample.csv', ['Content-Type' => 'text/csv']);
        }

        if ($format === 'xlsx') {
            $spreadsheet = new Spreadsheet;
            $sheet = $spreadsheet->getActiveSheet();

            foreach ($this->sampleRows() as $rowIndex => $row) {
                foreach (array_values($row) as $columnIndex => $value) {
                    $sheet->setCellValueByColumnAndRow($columnIndex + 1, $rowIndex + 1, $value);
                }
            }

            return Response::streamDownload(function () use ($spreadsheet): void {
                $writer = new Xlsx($spreadsheet);
                $writer->save('php://output');
            }, 'membership-import-sample.xlsx', [
                'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            ]);
        }

        abort(400, __('membership.admin.members.import.unsupported_format'));
    }

    public function import(): void
    {
        $this->validate([
            'importFile' => 'required|file|max:10240|mimes:csv,txt,xlsx,xls',
        ]);

        $admin = Auth::guard('admin')->user();
        abort_unless($admin, 403);

        $storedPath = $this->importFile->storeAs(
            'imports/members',
            now()->format('YmdHis').'-'.$this->importFile->getClientOriginalName(),
            'local'
        );

        $batch = MembershipImportBatch::query()->create([
            'admin_user_id' => $admin->id,
            'source_filename' => $this->importFile->getClientOriginalName(),
            'stored_disk' => 'local',
            'stored_path' => $storedPath,
            'status' => 'pending',
        ]);

        ProcessImportBatch::dispatch($batch);

        $this->dispatch('importQueued', batchId: $batch->id);

        $this->lastBatchId = $batch->id;
        $this->statusMessage = __('membership.admin.members.import_queued', ['id' => $batch->id]);
        $this->reset('importFile');
    }

    public function render(): View
    {
        return view('livewire.admin.membership.member-import')
            ->layout('layouts.dashboard', [
                'title' => __('membership.admin.members.import.title'),
            ]);
    }

    /**
     * term_end is deliberately NOT a column here — AdminOnboardService
     * derives it (and grace_expires_at) from term_start via
     * MembershipTermResolver, the same RenewalAnchor-backed policy the public
     * applicant path uses. Offering a term_end column would invite an admin
     * to fill in an expiry that then silently goes nowhere (MemberImportService
     * drops it during row normalization).
     *
     * @return array<int, array<int, string>>
     */
    private function sampleRows(): array
    {
        return [
            [
                'name',
                'email',
                'phone',
                'membership_type_code',
                'term_status',
                'term_start',
            ],
            [
                'Everest Spirits Pvt. Ltd.',
                'everest@example.com',
                '+977-1-5551234',
                '11',
                'active',
                now()->format('Y-m-d'),
            ],
            [
                'Sagarmatha Imports',
                'imports@example.com',
                '+977-1-5555678',
                '22',
                'pending',
                now()->addDays(5)->format('Y-m-d'),
            ],
        ];
    }
}
