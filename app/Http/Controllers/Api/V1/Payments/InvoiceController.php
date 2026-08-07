<?php

namespace App\Http\Controllers\Api\V1\Payments;

use App\Http\Controllers\Controller;
use App\Models\Invoice;
use App\Services\Payments\PaymentArtifactService;
use App\Support\Api\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Storage;

class InvoiceController extends Controller
{
    public function __construct(private readonly PaymentArtifactService $artifacts) {}

    public function index(): JsonResponse
    {
        $user = request()->user();

        $locale = request()->input('lang', app()->getLocale());
        $status = request()->input('status');
        $invoiceType = request()->input('invoice_type');
        $membershipTypeId = request()->integer('membership_type_id');
        $issuedFrom = request()->input('issued_from');
        $issuedTo = request()->input('issued_to');

        $invoices = Invoice::query()
            ->whereHas('membershipRequest', fn ($query) => $query->where('user_id', $user->id))
            ->with(['paymentMethod.paymentAccounts.qrCodeFile'])
            ->when($status, fn ($query) => $query->where('status', $status))
            ->when($invoiceType, fn ($query) => $query->where('invoice_type', $invoiceType))
            ->when($membershipTypeId, function ($query) use ($membershipTypeId): void {
                $query->whereHas('membershipRequest', fn ($nested) => $nested->where('membership_type_id', $membershipTypeId));
            })
            ->when($issuedFrom, fn ($query) => $query->whereDate('issued_at', '>=', $issuedFrom))
            ->when($issuedTo, fn ($query) => $query->whereDate('issued_at', '<=', $issuedTo))
            ->latest('issued_at')
            ->cursorPaginate(max(5, min((int) request()->integer('page_size', 15), 50)));

        $items = $invoices->map(fn (Invoice $invoice) => $this->transformInvoice($invoice, $locale))->values();

        return ApiResponse::paginated(
            ['items' => $items],
            $invoices,
            [
                'page_size' => $invoices->perPage(),
                'filters' => array_filter([
                    'status' => $status,
                    'invoice_type' => $invoiceType,
                    'membership_type_id' => $membershipTypeId,
                    'issued_from' => $issuedFrom,
                    'issued_to' => $issuedTo,
                ]),
            ]
        );
    }

    public function show(Invoice $invoice): JsonResponse
    {
        return $this->showForUser($invoice, request()->user(), request()->input('lang', app()->getLocale()));
    }

    /**
     * Serialize a single invoice for a specific user (ownership-checked).
     *
     * Shared by the member /invoices/{id} endpoint and the applicant
     * /membership/application/invoice endpoint so both return byte-identical
     * JSON without depending on global request state.
     */
    public function showForUser(Invoice $invoice, \App\Models\User $user, ?string $locale = null): JsonResponse
    {
        $locale ??= app()->getLocale();

        if (! $this->artifacts->invoiceBelongsToUser($invoice, $user->id)) {
            return ApiResponse::error('NOT_FOUND', __('Invoice not found.'), [], 404);
        }

        $invoice->load([
            'paymentMethod.paymentAccounts.qrCodeFile',
            'payments' => fn ($query) => $query->latest('submitted_at'),
        ]);

        return ApiResponse::success([
            'invoice' => array_merge(
                $this->transformInvoice($invoice, $locale),
                [
                    'payments' => $invoice->payments->map(fn ($payment) => [
                        'id' => $payment->id,
                        'status' => $payment->status,
                        'submitted_at' => optional($payment->submitted_at)->toIso8601String(),
                        'reviewed_at' => optional($payment->reviewed_at)->toIso8601String(),
                        'review_notes' => $payment->review_notes,
                    ])->values()->all(),
                    'download' => $this->artifacts->invoiceDownloadUrl($user, $invoice),
                ]
            ),
        ]);
    }

    public function download(Invoice $invoice): JsonResponse
    {
        $user = request()->user();

        if (! $this->artifacts->invoiceBelongsToUser($invoice, $user->id)) {
            return ApiResponse::error('NOT_FOUND', __('Invoice not found.'), [], 404);
        }

        $download = $this->artifacts->invoiceDownloadUrl($user, $invoice);

        if (! $download) {
            return ApiResponse::error('NOT_FOUND', __('Invoice PDF not available.'), [], 404);
        }

        return ApiResponse::success([
            'download' => $download,
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    private function transformInvoice(Invoice $invoice, ?string $locale = null): array
    {
        $locale ??= app()->getLocale();

        return [
            'id' => $invoice->id,
            'reference' => $invoice->reference_no,
            'status' => $invoice->status,
            'invoice_type' => $invoice->invoice_type,
            'amount_npr' => (float) $invoice->amount_npr,
            'issued_at' => optional($invoice->issued_at)->toIso8601String(),
            'due_at' => optional($invoice->due_at)->toIso8601String(),
            'paid_at' => optional($invoice->paid_at)->toIso8601String(),
            'membership_type' => $invoice->membershipRequest?->membershipType
                ? ($locale === 'ne' && $invoice->membershipRequest->membershipType->name_ne
                    ? $invoice->membershipRequest->membershipType->name_ne
                    : $invoice->membershipRequest->membershipType->name_en)
                : null,
            'payment_method' => $invoice->paymentMethod ? [
                'code' => $invoice->paymentMethod->code,
                'name_en' => $invoice->paymentMethod->name_en,
                'name_ne' => $invoice->paymentMethod->name_ne,
                'instructions_en' => $invoice->paymentMethod->instructions_en,
                'instructions_ne' => $invoice->paymentMethod->instructions_ne,
            ] : null,
            'payment_accounts' => $invoice->paymentMethod
                ? $invoice->paymentMethod->paymentAccounts->map(function ($account) use ($locale) {
                    $qrUrl = null;
                    if ($account->qrCodeFile) {
                        $qrUrl = Storage::disk($account->qrCodeFile->disk)->url($account->qrCodeFile->path);
                    }

                    return [
                        'id' => $account->id,
                        'label' => $account->label,
                        'account_name' => $locale === 'ne' && $account->account_name_ne ? $account->account_name_ne : $account->account_name_en,
                        'account_number' => $account->account_number,
                        'bank_name' => $locale === 'ne' && $account->bank_name_ne ? $account->bank_name_ne : $account->bank_name_en,
                        'branch' => $locale === 'ne' && $account->branch_ne ? $account->branch_ne : $account->branch_en,
                        'instructions' => $locale === 'ne' && $account->instructions_ne ? $account->instructions_ne : $account->instructions_en,
                        'qr_code_file_id' => $account->qr_code_file_id,
                        'qr_code_url' => $qrUrl,
                    ];
                })->values()->all()
                : [],
        ];
    }
}
