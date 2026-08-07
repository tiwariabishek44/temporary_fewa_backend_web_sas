<?php

namespace App\Http\Controllers\Api\V1\Payments;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\Payments\StorePaymentRequest;
use App\Models\File;
use App\Models\Invoice;
use App\Models\Payment;
use App\Models\PaymentMethodAccount;
use App\Services\Payments\ManualSlipService;
use App\Services\Payments\PaymentArtifactService;
use App\Support\Api\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

class PaymentController extends Controller
{
    public function __construct(private readonly PaymentArtifactService $artifacts) {}

    public function index(Request $request): JsonResponse
    {
        $pageSize = max(5, min((int) $request->integer('page_size', 20), 50));
        $cursor = $request->query('cursor');
        $locale = $request->query('lang', app()->getLocale());

        $query = Payment::query()
            ->with(['invoice.membershipRequest', 'paymentMethod'])
            ->where(function ($builder) use ($request): void {
                $builder->whereHas('invoice.membershipRequest', fn ($inner) => $inner->where('user_id', $request->user()->id))
                    ->orWhereHas('invoice.member', fn ($inner) => $inner->where('user_id', $request->user()->id));
            })
            ->latest('submitted_at')
            ->latest('id');

        $paginator = $query->cursorPaginate(
            perPage: $pageSize,
            cursor: $cursor,
            cursorName: 'cursor'
        );

        $items = $paginator->getCollection()
            ->map(fn (Payment $payment) => $this->transformPaymentSummary($payment, $locale))
            ->values()
            ->all();

        return ApiResponse::success(
            ['items' => $items],
            [
                'next_cursor' => optional($paginator->nextCursor())->encode(),
                'prev_cursor' => optional($paginator->previousCursor())->encode(),
                'page_size' => $paginator->perPage(),
            ]
        );
    }

    public function store(StorePaymentRequest $request, ManualSlipService $manualSlipService): JsonResponse
    {
        $validated = $request->validated();

        $invoice = Invoice::query()
            ->where('id', $validated['invoice_id'])
            ->whereHas('membershipRequest', fn ($query) => $query->where('user_id', $request->user()->id))
            ->with(['paymentMethod.paymentAccounts' => fn ($query) => $query->orderBy('sort_order')->where('is_active', true)])
            ->first();

        if (! $invoice) {
            return ApiResponse::error('NOT_FOUND', __('Invoice not found.'), [], 404);
        }

        $paymentMethod = $invoice->paymentMethod;

        if (($validated['payment_method_code'] ?? null) && $paymentMethod) {
            if ($paymentMethod->code !== $validated['payment_method_code']) {
                return ApiResponse::error('PAYMENT_METHOD_MISMATCH', __('The selected payment method is not available for this invoice.'), [], 422);
            }
        }

        $account = null;
        if (! empty($validated['payment_method_account_id'])) {
            $account = PaymentMethodAccount::query()
                ->where('id', $validated['payment_method_account_id'])
                ->where('is_active', true)
                ->first();

            if (! $account || $account->payment_method_id !== $paymentMethod?->id) {
                return ApiResponse::error('PAYMENT_METHOD_ACCOUNT_INVALID', __('Selected payment instructions are not available.'), [], 422);
            }
        } elseif ($paymentMethod && $paymentMethod->paymentAccounts->isNotEmpty()) {
            $account = $paymentMethod->paymentAccounts->first();
        }

        // Owner-scope the slip file: it must be a private file the caller owns,
        // so one user can't submit another user's uploaded file as their slip.
        $file = File::query()
            ->where('id', $validated['slip_file_id'])
            ->where('scope', 'private')
            ->where('owner_user_id', $request->user()->id)
            ->first();

        if (! $file) {
            return ApiResponse::error('VALIDATION_ERROR', __('Selected slip file is invalid.'), [
                'slip_file_id' => [__('Selected slip file is invalid.')],
            ], 422);
        }

        try {
            $payment = $manualSlipService->submitSlip($invoice, $file, $request->user()->id, $account);
        } catch (ValidationException $exception) {
            return ApiResponse::error('VALIDATION_ERROR', __('Unable to submit payment slip.'), $exception->errors(), 422);
        }

        return ApiResponse::success([
            'payment' => [
                'id' => $payment->id,
                'status' => $payment->status,
                'submitted_at' => optional($payment->submitted_at)->toIso8601String(),
            ],
        ], status: 201);
    }

    public function show(Request $request, Payment $payment): JsonResponse
    {
        $payment->load(['invoice.membershipRequest', 'invoice.member', 'paymentMethod', 'paymentMethodAccount', 'slipFile', 'receiptFile']);

        if (! $this->artifacts->paymentBelongsToUser($payment, $request->user()->id)) {
            return ApiResponse::error('NOT_FOUND', __('Payment not found.'), [], 404);
        }

        return ApiResponse::success([
            'payment' => $this->transformPaymentDetail($payment, $request->query('lang', app()->getLocale())),
        ]);
    }

    public function status(Request $request, Payment $payment): JsonResponse
    {
        $payment->load(['invoice.membershipRequest', 'invoice.member']);

        if (! $this->artifacts->paymentBelongsToUser($payment, $request->user()->id)) {
            return ApiResponse::error('NOT_FOUND', __('Payment not found.'), [], 404);
        }

        $payment->forceFill([
            'status_last_checked_at' => now(),
        ])->save();

        return ApiResponse::success([
            'payment' => [
                'id' => $payment->id,
                'status' => $payment->status,
                'status_last_checked_at' => optional($payment->status_last_checked_at)->toIso8601String(),
            ],
        ]);
    }

    public function receipt(Request $request, Payment $payment): JsonResponse
    {
        $payment->load(['invoice.membershipRequest', 'invoice.member', 'receiptFile']);

        if (! $this->artifacts->paymentBelongsToUser($payment, $request->user()->id)) {
            return ApiResponse::error('NOT_FOUND', __('Payment not found.'), [], 404);
        }

        $download = $this->artifacts->paymentReceiptDownloadUrl($request->user(), $payment);

        return ApiResponse::success([
            'receipt' => [
                'available' => (bool) $download,
                'download' => $download,
            ],
        ]);
    }

    private function transformPaymentSummary(Payment $payment, string $locale): array
    {
        return [
            'id' => $payment->id,
            'status' => $payment->status,
            'amount_npr' => (float) $payment->amount_npr,
            'method' => $payment->method,
            'submitted_at' => optional($payment->submitted_at)->toIso8601String(),
            'invoice' => $payment->invoice ? [
                'id' => $payment->invoice->id,
                'reference' => $payment->invoice->reference_no,
                'invoice_type' => $payment->invoice->invoice_type,
            ] : null,
            'payment_method' => $payment->paymentMethod ? [
                'code' => $payment->paymentMethod->code,
                'name' => $locale === 'ne' && $payment->paymentMethod->name_ne ? $payment->paymentMethod->name_ne : $payment->paymentMethod->name_en,
            ] : null,
        ];
    }

    private function transformPaymentDetail(Payment $payment, string $locale): array
    {
        return [
            'id' => $payment->id,
            'status' => $payment->status,
            'amount_npr' => (float) $payment->amount_npr,
            'method' => $payment->method,
            'submitted_at' => optional($payment->submitted_at)->toIso8601String(),
            'reviewed_at' => optional($payment->reviewed_at)->toIso8601String(),
            'review_notes' => $payment->review_notes,
            'status_last_checked_at' => optional($payment->status_last_checked_at)->toIso8601String(),
            'payment_method' => $payment->paymentMethod ? [
                'code' => $payment->paymentMethod->code,
                'name' => $locale === 'ne' && $payment->paymentMethod->name_ne ? $payment->paymentMethod->name_ne : $payment->paymentMethod->name_en,
            ] : null,
            'payment_method_account' => $payment->paymentMethodAccount ? [
                'id' => $payment->paymentMethodAccount->id,
                'label' => $payment->paymentMethodAccount->label,
                'account_name' => $locale === 'ne' && $payment->paymentMethodAccount->account_name_ne ? $payment->paymentMethodAccount->account_name_ne : $payment->paymentMethodAccount->account_name_en,
                'account_number' => $payment->paymentMethodAccount->account_number,
                'bank_name' => $locale === 'ne' && $payment->paymentMethodAccount->bank_name_ne ? $payment->paymentMethodAccount->bank_name_ne : $payment->paymentMethodAccount->bank_name_en,
            ] : null,
            'slip' => $payment->slip_file_id ? [
                'file_id' => $payment->slip_file_id,
                'original_name' => $payment->slip_original_name,
                'mime' => $payment->slip_mime,
                'size' => (int) $payment->slip_size,
            ] : null,
            'receipt_available' => (bool) $payment->receipt_file_id,
        ];
    }
}
