<?php

namespace App\Http\Controllers\Admin\Exports;

use App\Http\Controllers\Controller;
use App\Support\Reports\MembershipReportQuery;
use Illuminate\Http\Request;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Streaming CSV / XLSX exports for the Membership report.
 *
 * Relocated out of App\Livewire\Admin\Reports\MembershipReport::exportCsv/exportXlsx
 * because a Livewire action returning a file response is base64-buffered whole by
 * SupportFileDownloads (→ OOM). The Livewire component redirects here; the route is
 * gated by the same `reports.membership.export` permission the action enforced.
 * Filters arrive as query params mirroring MembershipReport::filters().
 */
class MembershipReportExportController extends Controller
{
    public function csv(Request $request): StreamedResponse
    {
        $filters = $this->filters($request);
        $filename = 'membership-report-'.now()->format('Ymd-His').'.csv';

        $callback = function () use ($filters): void {
            $handle = fopen('php://output', 'w');

            fputcsv($handle, [
                __('reports.membership.table.member_code'),
                __('reports.membership.table.member_name'),
                __('reports.membership.table.membership_type'),
                __('reports.membership.table.status'),
                __('reports.membership.table.renewals'),
                __('reports.membership.table.invoices'),
                __('reports.membership.table.payments_count'),
                __('reports.membership.table.payments_total'),
                __('reports.membership.table.last_paid_at'),
            ]);

            MembershipReportQuery::members($filters)
                ->cursor()
                ->each(function ($member) use ($handle): void {
                    $currentTerm = $member->currentMembershipTerm;
                    $memberType = $member->membershipType;
                    $lastPaidAt = $member->last_paid_at ? \Illuminate\Support\Carbon::parse($member->last_paid_at) : null;

                    fputcsv($handle, [
                        $member->member_code ?: '—',
                        $member->user?->name ?? '—',
                        $memberType ? (app()->getLocale() === 'ne' && $memberType->name_ne ? $memberType->name_ne : $memberType->name_en) : '—',
                        $currentTerm?->status ?? 'pending',
                        (int) $member->renewals_count,
                        (int) $member->invoices_count,
                        (int) $member->payments_succeeded_count,
                        number_format((float) $member->payments_succeeded_sum, 2),
                        $lastPaidAt?->format('Y-m-d') ?? '—',
                    ]);
                });

            fclose($handle);
        };

        return response()->streamDownload($callback, $filename, [
            'Content-Type' => 'text/csv',
        ]);
    }

    public function xlsx(Request $request): StreamedResponse
    {
        $filters = $this->filters($request);
        $filename = 'membership-report-'.now()->format('Ymd-His').'.xlsx';

        $callback = function () use ($filters): void {
            $spreadsheet = new Spreadsheet;
            $sheet = $spreadsheet->getActiveSheet();
            $sheet->setTitle('Membership');

            $sheet->fromArray([
                [
                    __('reports.membership.table.member_code'),
                    __('reports.membership.table.member_name'),
                    __('reports.membership.table.membership_type'),
                    __('reports.membership.table.status'),
                    __('reports.membership.table.renewals'),
                    __('reports.membership.table.invoices'),
                    __('reports.membership.table.payments_count'),
                    __('reports.membership.table.payments_total'),
                    __('reports.membership.table.last_paid_at'),
                ],
            ]);

            $row = 2;

            foreach (MembershipReportQuery::members($filters)->cursor() as $member) {
                /** @var \App\Models\Member $member */
                $currentTerm = $member->currentMembershipTerm;
                $type = $member->membershipType;
                $lastPaidAt = $member->last_paid_at ? \Illuminate\Support\Carbon::parse($member->last_paid_at) : null;

                $sheet->setCellValueExplicit("A{$row}", $member->member_code ?? '-', DataType::TYPE_STRING);
                $sheet->setCellValue("B{$row}", $member->user?->name ?? '-');
                $sheet->setCellValue("C{$row}", $type ? (app()->getLocale() === 'ne' && $type->name_ne ? $type->name_ne : $type->name_en) : '-');
                $sheet->setCellValue("D{$row}", __($currentTerm?->status ? 'membership.status.'.$currentTerm->status : 'membership.status.pending'));
                $sheet->setCellValue("E{$row}", (int) $member->renewals_count);
                $sheet->setCellValue("F{$row}", (int) $member->invoices_count);
                $sheet->setCellValue("G{$row}", (int) $member->payments_succeeded_count);
                $sheet->setCellValue("H{$row}", (float) $member->payments_succeeded_sum);
                $sheet->setCellValue("I{$row}", $lastPaidAt?->format('Y-m-d') ?? '-');

                $row++;
            }

            foreach (range('A', 'I') as $column) {
                $sheet->getColumnDimension($column)->setAutoSize(true);
            }

            $writer = new Xlsx($spreadsheet);
            $writer->save('php://output');
            $spreadsheet->disconnectWorksheets();
        };

        return response()->streamDownload($callback, $filename, [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        ]);
    }

    /**
     * Mirror of App\Livewire\Admin\Reports\MembershipReport::filters().
     *
     * @return array<string, mixed>
     */
    private function filters(Request $request): array
    {
        return [
            'search' => $request->query('search'),
            'status' => $request->query('status'),
            'membership_type' => $request->filled('membership_type') ? (int) $request->query('membership_type') : null,
            'renewal_bucket' => $request->query('renewal_bucket'),
            'invoice_bucket' => $request->query('invoice_bucket'),
            'has_payments' => $request->query('has_payments'),
            'range' => $request->query('range', 'all'),
            'year' => $request->query('year'),
            'month' => $request->query('month'),
            'from' => $request->query('from'),
            'to' => $request->query('to'),
        ];
    }
}
