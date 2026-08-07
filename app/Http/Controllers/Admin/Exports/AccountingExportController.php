<?php

namespace App\Http\Controllers\Admin\Exports;

use App\Http\Controllers\Controller;
use App\Models\AccountingTransaction;
use App\Services\Accounting\AccountingReportQuery;
use Illuminate\Http\Request;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Streaming CSV / XLSX exports for the Accounting transactions list and the
 * period-summary report.
 *
 * Relocated out of App\Livewire\Admin\Accounting\TransactionTable and ReportPage
 * (a Livewire file response is base64-buffered whole → OOM). The Livewire
 * components redirect here; the routes sit behind module:accounting + the same
 * `accounting.export` permission the actions enforced. Filters mirror each
 * component's own filters().
 */
class AccountingExportController extends Controller
{
    /**
     * Transactions CSV — mirror of TransactionTable::exportCsv().
     */
    public function transactionsCsv(Request $request): StreamedResponse
    {
        $filters = $this->transactionFilters($request);
        $filename = 'accounting-transactions-'.now()->format('Ymd-His').'.csv';

        $callback = function () use ($filters): void {
            $handle = fopen('php://output', 'w');

            fputcsv($handle, [
                __('accounting.labels.date'),
                __('accounting.labels.type'),
                __('accounting.labels.category'),
                __('accounting.labels.payee_or_payer'),
                __('accounting.labels.reference_no'),
                __('accounting.labels.amount_npr'),
                __('accounting.labels.payment_method'),
                __('accounting.labels.description'),
            ]);

            app(AccountingReportQuery::class)->transactions($filters)
                ->cursor()
                ->each(function (AccountingTransaction $t) use ($handle): void {
                    fputcsv($handle, [
                        $t->occurred_on?->toDateString() ?? '',
                        $t->type,
                        $t->category?->name_en ?? '—',
                        $t->payee_or_payer ?? '—',
                        $t->reference_no ?? '',
                        number_format((float) $t->amount_npr, 2, '.', ''),
                        $t->paymentMethod?->name_en ?? '',
                        $t->description ?? '',
                    ]);
                });

            fclose($handle);
        };

        return response()->streamDownload($callback, $filename, [
            'Content-Type' => 'text/csv',
        ]);
    }

    /**
     * Transactions XLSX — mirror of TransactionTable::exportXlsx().
     */
    public function transactionsXlsx(Request $request): StreamedResponse
    {
        $filters = $this->transactionFilters($request);
        $filename = 'accounting-transactions-'.now()->format('Ymd-His').'.xlsx';

        $callback = function () use ($filters): void {
            $spreadsheet = new Spreadsheet;
            $sheet = $spreadsheet->getActiveSheet();
            $sheet->setTitle('Transactions');

            $sheet->fromArray([[
                __('accounting.labels.date'),
                __('accounting.labels.type'),
                __('accounting.labels.category'),
                __('accounting.labels.payee_or_payer'),
                __('accounting.labels.reference_no'),
                __('accounting.labels.amount_npr'),
                __('accounting.labels.payment_method'),
                __('accounting.labels.description'),
            ]]);

            $row = 2;
            foreach (app(AccountingReportQuery::class)->transactions($filters)->cursor() as $t) {
                /** @var AccountingTransaction $t */
                $sheet->setCellValue("A{$row}", $t->occurred_on?->toDateString() ?? '');
                $sheet->setCellValue("B{$row}", $t->type);
                $sheet->setCellValue("C{$row}", $t->category?->name_en ?? '—');
                $sheet->setCellValue("D{$row}", $t->payee_or_payer ?? '—');
                $sheet->setCellValue("E{$row}", $t->reference_no ?? '');
                $sheet->setCellValue("F{$row}", (float) $t->amount_npr);
                $sheet->setCellValue("G{$row}", $t->paymentMethod?->name_en ?? '');
                $sheet->setCellValue("H{$row}", $t->description ?? '');
                $row++;
            }

            foreach (range('A', 'H') as $column) {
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
     * Period-summary report CSV — mirror of ReportPage::exportCsv().
     */
    public function reportCsv(Request $request): StreamedResponse
    {
        $filters = $this->reportFilters($request);
        $filename = 'accounting-report-'.now()->format('Ymd-His').'.csv';
        $byCategory = app(AccountingReportQuery::class)->byCategory($filters);

        $callback = function () use ($byCategory): void {
            $handle = fopen('php://output', 'w');
            fputcsv($handle, [
                __('accounting.labels.type'),
                __('accounting.labels.category'),
                __('accounting.reports.col_amount'),
                __('accounting.reports.col_count'),
            ]);

            foreach ($byCategory as $row) {
                fputcsv($handle, [
                    $row['type'],
                    $row['name_en'] ?? '—',
                    number_format((float) ($row['total'] ?? 0), 2, '.', ''),
                    (int) ($row['count'] ?? 0),
                ]);
            }

            fclose($handle);
        };

        return response()->streamDownload($callback, $filename, [
            'Content-Type' => 'text/csv',
        ]);
    }

    /**
     * Period-summary report XLSX — mirror of ReportPage::exportXlsx().
     */
    public function reportXlsx(Request $request): StreamedResponse
    {
        $filters = $this->reportFilters($request);
        $filename = 'accounting-report-'.now()->format('Ymd-His').'.xlsx';

        $callback = function () use ($filters): void {
            $byCategory = app(AccountingReportQuery::class)->byCategory($filters);

            $spreadsheet = new Spreadsheet;
            $sheet = $spreadsheet->getActiveSheet();
            $sheet->setTitle('Report');

            $sheet->fromArray([[
                __('accounting.labels.type'),
                __('accounting.labels.category'),
                __('accounting.reports.col_amount'),
                __('accounting.reports.col_count'),
            ]]);

            $row = 2;
            foreach ($byCategory as $entry) {
                $sheet->setCellValue("A{$row}", $entry['type']);
                $sheet->setCellValue("B{$row}", $entry['name_en'] ?? '—');
                $sheet->setCellValue("C{$row}", (float) ($entry['total'] ?? 0));
                $sheet->setCellValue("D{$row}", (int) ($entry['count'] ?? 0));
                $row++;
            }

            foreach (range('A', 'D') as $col) {
                $sheet->getColumnDimension($col)->setAutoSize(true);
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
     * Mirror of App\Livewire\Admin\Accounting\TransactionTable::filters().
     *
     * @return array<string, mixed>
     */
    private function transactionFilters(Request $request): array
    {
        $type = $request->query('type', 'all');

        return [
            'type' => $type === 'all' ? null : $type,
            'category_id' => $request->filled('category_id') ? (int) $request->query('category_id') : null,
            'range' => $request->query('range', 'this_month'),
            'from' => $request->query('from'),
            'to' => $request->query('to'),
            'payment_method_id' => $request->filled('payment_method_id') ? (int) $request->query('payment_method_id') : null,
            'include_mirrored' => $request->boolean('include_mirrored', true),
            'search' => $request->query('search'),
        ];
    }

    /**
     * Mirror of App\Livewire\Admin\Accounting\ReportPage::filters() — including
     * the fiscal_year → this_year date-window substitution.
     *
     * @return array<string, mixed>
     */
    private function reportFilters(Request $request): array
    {
        $range = $request->query('range', 'this_month');

        if ($range === 'fiscal_year') {
            $range = 'this_year';
        }

        return [
            'range' => $range,
            'from' => $request->query('from'),
            'to' => $request->query('to'),
        ];
    }
}
