<?php

namespace App\Livewire\User\Membership;

use App\Models\MembershipRequest;
use App\Support\Membership\RegistrationFieldRenderer;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Auth;
use Livewire\Component;

/**
 * Member-facing panel that surfaces, on the web dashboard/profile:
 *   1. the clear status of the member's latest membership-request submission
 *      (localized status badge + payment status + any review notes /
 *      needs-more-info reason the reviewer left), and
 *   2. every custom registration field the member submitted during
 *      registration, each rendered with its bilingual label and a
 *      human-readable value (option labels, place names, joined checkboxes —
 *      never a raw code or JSON blob).
 *
 * Submitted answers live only on the MembershipRequest (no Member-level copy on
 * onboarding), so even approved members read their values back through the
 * latest request here. Renders a graceful empty state when the user has never
 * submitted a request.
 */
class SubmissionSummary extends Component
{
    public function render(RegistrationFieldRenderer $renderer): View
    {
        $user = Auth::guard('web')->user();

        /** @var MembershipRequest|null $request */
        $request = $user
            ? $user->membershipRequests()
                ->with([
                    'membershipType',
                    'fieldValues' => fn ($q) => $q->orderBy('id'),
                    'fieldValues.registrationField',
                ])
                ->latest('submitted_at')
                ->latest('id')
                ->first()
            : null;

        $locale = app()->getLocale();

        $fields = [];
        if ($request) {
            foreach ($request->fieldValues as $fieldValue) {
                $field = $fieldValue->registrationField;
                if (! $field) {
                    continue;
                }

                $rendered = $renderer->toText($field, $fieldValue->value, $locale);

                // File answers surface as preview/download links rather than a
                // bare filename string; everything else renders as text.
                $fileLinks = $field->field_type === \App\Models\RegistrationField::TYPE_FILE
                    ? $renderer->fileLinks($field, $fieldValue->value)
                    : [];

                // Skip rows with nothing to show: blank text AND (for file fields)
                // no resolvable links.
                if (($rendered === RegistrationFieldRenderer::EMPTY || $rendered === '') && $fileLinks === []) {
                    continue;
                }

                $fields[] = [
                    'order' => $field->order_index ?? 0,
                    'label_en' => $field->label_en ?? $field->code,
                    'label_ne' => $field->label_ne,
                    'value' => $rendered,
                    'links' => $fileLinks,
                ];
            }

            // Mirror the registration-field ordering (order_index, then id).
            usort($fields, static fn (array $a, array $b): int => $a['order'] <=> $b['order']);
        }

        return view('livewire.user.membership.submission-summary', [
            'request' => $request,
            'fields' => $fields,
            'statusBadgeClass' => $request ? $this->statusBadgeClass($request->status) : '',
            'membershipTypeName' => $request?->membershipType
                ? ($request->membershipType->{'name_'.$locale} ?? $request->membershipType->name_en)
                : null,
        ]);
    }

    /**
     * Tailwind classes for the localized status badge, keyed by request status.
     * Uses the tenant design-token colors (success/danger/warning/brand).
     */
    private function statusBadgeClass(string $status): string
    {
        return match ($status) {
            'approved' => 'bg-status-success/10 text-status-success',
            'rejected' => 'bg-status-danger/10 text-status-danger',
            'needs_more_info' => 'bg-status-warning/10 text-status-warning',
            'awaiting_payment' => 'bg-brand-primary/10 text-brand-primary',
            default => 'bg-surface text-text-muted', // pending_review and any other
        };
    }
}
