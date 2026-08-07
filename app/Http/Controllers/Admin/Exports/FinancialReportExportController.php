<?php

namespace App\Http\Controllers\Admin\Exports;

use App\Http\Controllers\Controller;
use App\Models\Payment;
use App\Support\Reports\FinancialReportQuery;
use Illuminate\Http\Request;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Streaming CSV / XLSX exports for the Financial report.
 *
 * Relocated out of App\Livewire\Admin\Reports\FinancialReport::exportCsv/exportXlsx
 * (a Livewire file response is base64-buffered whole → OOM). The Livewire component
 * redirects here; the route is gated by the same `reports.financial.export`
 * permission the action enforced. Filters mirror FinancialReport::filters().
 */
class FinancialReportExportController extends Controller
{
    public function csv(Request $request): StreamedResponse
    {
        $filters = $this->filters($request);
        $filename = 'financial-transactions-'.now()->format('Ymd-His').'.csv';

        $callback = function () use ($filters): void {
            $handle = fopen('php://output', 'w');

            fputcsv($handle, [
                __('reports.financial.table.reference'),
                __('reports.financial.table.member'),
                __('reports.financial.table.status'),
                __('reports.financial.table.method'),
                __('reports.financial.table.amount'),
                __('reports.financial.table.reviewed_at'),
            ]);

            FinancialReportQuery::transactions($filters)
                ->cursor()
                ->each(function (Payment $payment) use ($handle): void {
                    $invoice = $payment->invoice;
                    $memberUser = $invoice?->member?->user;
                    $reviewedAt = $payment->reviewed_at ?? $payment->submitted_at ?? $payment->created_at;

                    fputcsv($handle, [
                        $invoice?->reference_no ?? $payment->txn_ref ?? '—',
                        $memberUser?->name ?? $invoice?->membershipRequest?->name ?? '—',
                        $payment->status,
                        $payment->method,
                        number_format((float) $payment->amount_npr, 2),
                        optional($reviewedAt)?->format('Y-m-d H:i'),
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
        $filename = 'financial-transactions-'.now()->format('Ymd-His').'.xlsx';

        $callback = function () use ($filters): void {
            $spreadsheet = new Spreadsheet;
            $sheet = $spreadsheet->getActiveSheet();
            $sheet->setTitle('Transactions');

            $sheet->fromArray([
                [
                    __('reports.financial.table.reference'),
                    __('reports.financial.table.member'),
                    __('reports.financial.table.status'),
                    __('reports.financial.table.method'),
                    __('reports.financial.table.amount'),
                    __('reports.financial.table.reviewed_at'),
                    __('reports.financial.table.source'),
                ],
            ]);

            $row = 2;

            foreach (FinancialReportQuery::transactions($filters)->cursor() as $payment) {
                /** @var \App\Models\Payment $payment */
                $invoice = $payment->invoice;
                $memberUser = $invoice?->member?->user;
                $reviewedAt = $payment->reviewed_at ?? $payment->submitted_at ?? $payment->created_at;

                $sheet->setCellValueExplicit("A{$row}", $invoice?->reference_no ?? $payment->txn_ref ?? '-', DataType::TYPE_STRING);
                $sheet->setCellValue("B{$row}", $memberUser?->name ?? $invoice?->membershipRequest?->name ?? '-');
                $sheet->setCellValue("C{$row}", __('reports.financial.status.'.$payment->status));
                $sheet->setCellValue("D{$row}", ucfirst(str_replace('_', ' ', (string) $payment->method)));
                $sheet->setCellValue("E{$row}", (float) $payment->amount_npr);
                $sheet->setCellValue("F{$row}", optional($reviewedAt)?->format('Y-m-d H:i') ?? '-');
                $sheet->setCellValue("G{$row}", $payment->source ? ucfirst(str_replace('_', ' ', $payment->source)) : '-');

                $row++;
            }

            foreach (range('A', 'G') as $column) {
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
     * Mirror of App\Livewire\Admin\Reports\FinancialReport::filters().
     *
     * @return array<string, mixed>
     */
    private function filters(Request $request): array
    {
        return [
            'search' => $request->query('search'),
            'status' => $request->query('status'),
            'method' => $request->query('method'),
            'source' => $request->query('source'),
            'range' => $request->query('range', 'all'),
            'year' => $request->query('year'),
            'month' => $request->query('month'),
            'from' => $request->query('from'),
            'to' => $request->query('to'),
        ];
    }
}
