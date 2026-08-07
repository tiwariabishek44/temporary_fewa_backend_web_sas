<?php

namespace App\Http\Controllers\Api\V1\Membership;

use App\Http\Controllers\Controller;
use App\Support\Api\ApiResponse;
use Illuminate\Http\JsonResponse;

class TermController extends Controller
{
    public function index(): JsonResponse
    {
        $user = request()->user();

        $member = $user?->member()
            ->with(['membershipType', 'memberships' => fn ($query) => $query
                ->with(['membershipType'])
                ->orderByDesc('term_start')])
            ->first();

        if (! $member) {
            return ApiResponse::success([
                'items' => [],
            ]);
        }

        $items = $member->memberships
            ->map(fn ($term) => [
                'id' => $term->id,
                'status' => $term->status,
                'term_start' => optional($term->term_start)->toDateString(),
                'term_end' => optional($term->term_end)->toDateString(),
                'is_lifetime' => (bool) $term->is_lifetime,
                'membership_type' => $term->membershipType ? [
                    'id' => $term->membershipType->id,
                    'name_en' => $term->membershipType->name_en,
                    'name_ne' => $term->membershipType->name_ne,
                ] : null,
                'pricing_plan' => $term->membershipType ? [
                    'id' => $term->membershipType->id,
                    'name_en' => $term->membershipType->name_en,
                    'name_ne' => $term->membershipType->name_ne,
                    'amount_npr' => (float) $term->membershipType->default_renewal_charge,
                    'registration_fee' => $term->membershipType->registrationFee(),
                    'renewal_fee' => (float) $term->membershipType->default_renewal_charge,
                    'is_free' => $term->membershipType->isFree(),
                ] : null,
                'renewed_from_membership_id' => $term->renewed_from_membership_id,
                'approved_at' => optional($term->approved_at)->toIso8601String(),
            ])
            ->values();

        return ApiResponse::success([
            'items' => $items,
        ]);
    }

    public function show(): JsonResponse
    {
        $user = request()->user();

        $member = $user?->member()
            ->with([
                'membershipType',
                'activeMembershipTerm.invoices' => fn ($query) => $query
                    ->latest('issued_at')
                    ->limit(3),
                'currentMembershipTerm.invoices' => fn ($query) => $query
                    ->latest('issued_at')
                    ->limit(3),
            ])
            ->first();

        // Show the term currently IN EFFECT (the active term). Only fall back to
        // the newest term of any status when there is no active term (a
        // brand-new pending first membership, or an all-expired history). This
        // stops a not-yet-started pending renewal — which carries a newer
        // term_start — from being surfaced as the current term with a doubled
        // expiry date and grace window.
        $term = $member?->activeMembershipTerm ?? $member?->currentMembershipTerm;

        if (! $member || ! $term) {
            return ApiResponse::success([
                'term' => null,
            ]);
        }

        $response = [
            'status' => $term->status,
            'term_start' => optional($term->term_start)->toDateString(),
            'term_end' => optional($term->term_end)->toDateString(),
            'grace_expires_at' => optional($term->grace_expires_at)->toIso8601String(),
            'member_code' => $member->member_code,
            'is_lifetime' => (bool) $term->is_lifetime,
            'membership_type' => [
                'id' => $member->membershipType?->id,
                'name_en' => $member->membershipType?->name_en,
                'name_ne' => $member->membershipType?->name_ne,
                'payment_mode' => $member->membershipType?->payment_mode ?? 'paid',
            ],
            'requires_payment' => $member->membershipType?->requiresPayment() ?? true,
            'invoices' => $term->invoices->map(fn ($invoice) => [
                'id' => $invoice->id,
                'reference' => $invoice->reference_no,
                'status' => $invoice->status,
                'invoice_type' => $invoice->invoice_type,
                'amount_npr' => (float) $invoice->amount_npr,
                'issued_at' => optional($invoice->issued_at)->toIso8601String(),
                'due_at' => optional($invoice->due_at)->toIso8601String(),
            ])->values(),
        ];

        $response['next_action'] = $this->determineNextAction($term->status, (bool) $term->is_lifetime);

        return ApiResponse::success([
            'term' => $response,
        ]);
    }

    private function determineNextAction(string $status, bool $isLifetime): ?array
    {
        if ($isLifetime) {
            return null;
        }

        return match ($status) {
            'pending' => [
                'code' => 'submit_documents',
                'label' => __('Please submit the remaining documents.'),
            ],
            'expired' => [
                'code' => 'renew',
                'label' => __('Renew membership'),
            ],
            'suspended' => [
                'code' => 'contact_support',
                'label' => __('Contact support for assistance.'),
            ],
            default => null,
        };
    }
}
