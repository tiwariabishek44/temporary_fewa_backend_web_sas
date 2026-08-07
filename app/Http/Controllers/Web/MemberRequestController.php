<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Models\Invoice;
use App\Models\MembershipRequest;
use App\Services\Documents\RequirementService;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Auth;

class MemberRequestController extends Controller
{
    public function __invoke(RequirementService $requirements): View
    {
        $user = Auth::guard('web')->user();

        /** @var MembershipRequest|null $latestRequest */
        $latestRequest = $user?->membershipRequests()
            ->with([
                'documents.documentType',
                'invoices.paymentMethod',
                'invoices.payments' => fn ($query) => $query->latest('submitted_at'),
            ])
            ->latest()
            ->first();

        if (! $latestRequest) {
            return view('membership.request-empty');
        }

        /** @var \App\Models\Invoice|null $invoice */
        $invoice = $latestRequest->invoices->sortByDesc('created_at')->first();
        $payments = $invoice?->payments ?? collect();

        $timeline = $this->buildTimeline($latestRequest, $invoice);

        $documentRequirements = $latestRequest->membership_type_id
            ? $requirements->requirementsForMembershipType($latestRequest->membership_type_id)
                ->filter(fn (array $item) => $item['is_active'])
                ->values()
            : collect();

        $documents = $documentRequirements->map(function (array $requirement) use ($latestRequest) {
            $document = $latestRequest->documents
                ->firstWhere('document_type_id', $requirement['document_type_id']);

            $status = $document?->status ?? 'missing';

            return [
                'requirement' => $requirement,
                'document' => $document,
                'status' => $status,
                'status_label' => match ($status) {
                    'approved' => __('membership.documents.status.approved'),
                    'rejected' => __('membership.documents.status.rejected'),
                    'pending' => __('membership.documents.status.pending'),
                    default => __('membership.documents.status.missing'),
                },
            ];
        });

        return view('membership.request-show', [
            'membershipRequest' => $latestRequest,
            'timeline' => $timeline,
            'invoice' => $invoice,
            'payments' => $payments,
            'documentEntries' => $documents,
        ]);
    }

    /**
     * @return array<int, array{label:string, description:string, completed:bool, timestamp:?string}>
     */
    private function buildTimeline(MembershipRequest $request, ?Invoice $invoice): array
    {
        $paymentStepTimestamp = null;

        if ($invoice) {
            if ($invoice->paid_at) {
                $paymentStepTimestamp = $invoice->paid_at->toDateTimeString();
            } elseif ($invoice->payments->isNotEmpty()) {
                $paymentStepTimestamp = optional($invoice->payments->first()?->submitted_at)->toDateTimeString();
            }
        }

        return [
            [
                'label' => __('membership.timeline.submitted'),
                'description' => __('membership.timeline.submitted_desc'),
                'completed' => true,
                'timestamp' => optional($request->submitted_at)->toDateTimeString(),
            ],
            [
                'label' => __('membership.timeline.review'),
                'description' => __('membership.timeline.review_desc'),
                'completed' => in_array($request->status, ['needs_more_info', 'awaiting_payment', 'approved']),
                'timestamp' => optional($request->reviewed_at)->toDateTimeString(),
            ],
            [
                'label' => __('membership.timeline.payment'),
                'description' => __('membership.timeline.payment_desc'),
                'completed' => $request->payment_status === 'paid',
                'timestamp' => $paymentStepTimestamp,
            ],
            [
                'label' => __('membership.timeline.approved'),
                'description' => __('membership.timeline.approved_desc'),
                'completed' => $request->status === 'approved',
                'timestamp' => $request->status === 'approved' ? optional($request->reviewed_at)->toDateTimeString() : null,
            ],
        ];
    }
}
