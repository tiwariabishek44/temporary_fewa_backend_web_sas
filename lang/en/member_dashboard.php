<?php

return [
    'title' => 'My Dashboard',
    'heading' => 'Welcome back, :name',
    'member_fallback' => 'Member',
    'subtitle' => 'Track your membership, payments, and renewal in one place.',
    'code_pending' => 'Code pending',
    'type_unknown' => 'Not set',

    'nav' => [
        'dashboard' => 'Dashboard',
        'payments' => 'Payments',
    ],

    'tabs' => [
        'aria' => 'Dashboard sections',
        'overview' => 'Overview',
        'payments' => 'Payments',
        'renewal' => 'Renewal',
    ],

    'overview' => [
        'summary_title' => 'Membership summary',
        'member_code' => 'Member code',
        'type' => 'Membership type',
        'documents' => 'Documents',
        'documents_missing' => 'Documents missing',
        'documents_complete' => 'All documents approved',
        'plan' => 'Renewal fee',
        'months_suffix' => ' mo',
        'profile_link' => 'View profile & details',
        'current_term_title' => 'Current term',
        'status' => 'Status',
        'start' => 'Start date',
        'end' => 'End date',
        'no_end' => 'No end date set',
        'lifetime' => 'Lifetime',
        'no_term' => 'Your first term will appear once activation completes.',
        'no_membership_title' => 'Membership activation in progress',
        'no_membership_body' => 'We are reviewing your submission. Track progress or start a new request if needed.',
        'track_request' => 'View request status',
    ],

    'payments' => [
        'outstanding_title' => 'Outstanding',
        'outstanding_total' => 'Outstanding amount',
        'outstanding_count' => ':count invoice(s) awaiting payment',
        'paid_title' => 'Paid invoices',
        'paid_hint' => 'Settled and verified',
        'history_title' => 'Invoices & payment status',
    ],

    // Strings for the reused member invoice list (App\Livewire\User\Invoices\Index),
    // shared by the Payments tab and the standalone /dashboard/invoices page.
    'invoices' => [
        'status_filter' => 'Filter invoices by status',

        // Tab labels. Keyed by the real Invoice::STATUS_* values (plus `all`) —
        // App\Support\Payments\MemberInvoiceState::memberFacingInvoiceStatuses()
        // derives the tab set from those constants, so a new status needs a key
        // here (and in lang/ne) and nothing else.
        'filter' => [
            'issued' => 'Issued',
            'paid' => 'Paid',
            'void' => 'Voided',
            'all' => 'All',
        ],

        // The member-facing state vocabulary (App\Support\Payments\MemberInvoiceState).
        // Shared verbatim by the list rows and the detail page.
        'state' => [
            'not_submitted' => 'Unpaid',
            'under_review' => 'Under review',
            'rejected' => 'Payment rejected',
            'settled' => 'Paid',
            'voided' => 'Voided',
            'scheduled' => 'Not issued yet',
        ],

        // A real empty state per tab, keyed by the tab.
        'empty' => [
            'issued' => [
                'title' => 'Nothing to pay',
                'body' => 'You have no unpaid invoices right now.',
            ],
            'paid' => [
                'title' => 'No paid invoices yet',
                'body' => 'Invoices you have settled will appear here.',
            ],
            'void' => [
                'title' => 'No voided invoices',
                'body' => 'Invoices cancelled by the organization will appear here.',
            ],
            'all' => [
                'title' => 'No invoices yet',
                'body' => 'When the organization issues you an invoice, it will show up here.',
            ],
        ],

        'col' => [
            'issued' => 'Issued',
            'due' => 'Due',
            'method' => 'Method',
            'status' => 'Status',
        ],

        'due_on' => 'Due :date',
        'overdue_on' => 'Overdue since :date',

        'view_details' => 'View details',
        'view_slip' => 'View the slip you sent',
        'view_rejected_slip' => 'View the rejected slip',
        'back_to_list' => 'Back to invoices',
        'submit_payment' => 'Submit payment',
        'resubmit_payment' => 'Re-submit payment',

        // State: slip uploaded, waiting on an admin. Deliberately reads as a
        // WAITING state — there is no call to action here.
        'review' => [
            'title' => 'Payment under review',
            'body' => 'We have received your payment slip. Our team is verifying it — no action is needed from you.',
            'submitted_on' => 'Submitted :date',
            'submitted_toast' => 'Payment slip submitted for review.',
        ],

        'rejected' => [
            'title' => 'Your payment was rejected',
            'reason_label' => 'Reason:',
            'no_reason' => 'No reason was given. Please contact the organization if this is unclear.',
            'reviewed_on' => 'Reviewed :date',
        ],

        'settled' => [
            'title' => 'Paid',
            'body' => 'This invoice is settled. :amount received, with thanks.',
            'paid_on' => 'Paid :date',
        ],

        'voided' => [
            'title' => 'This invoice was voided',
            'body' => 'The organization cancelled this invoice. Nothing is owed.',
        ],

        'scheduled' => [
            'title' => 'Not issued yet',
            'body' => 'This invoice has not been issued to you yet. You will be notified when it is.',
        ],

        'pay' => [
            'title' => 'Pay this invoice',
            'body' => 'Transfer the amount using the details below, then upload the confirmation slip.',
            'choose_account' => 'Choose the account you paid into',
            'no_accounts' => 'No payment instructions are configured. Please contact the organization for help.',
            'upload_label' => 'Upload your payment slip',
            'upload_hint' => 'PDF, JPG or PNG — up to 5 MB.',
            'submitting' => 'Submitting…',
        ],

        'history' => [
            'title' => 'Payment history',
            'submitted_on' => 'Submitted :date',
            'reviewed_on' => 'Reviewed :date',
        ],

        'errors' => [
            'not_accepting_payment' => 'This invoice is not accepting a payment right now. Refresh the page to see its current status.',
        ],
    ],

    'renewal' => [
        'title' => 'Membership renewal',
        'not_eligible' => 'Renewal is not available right now.',
        'no_membership' => 'No active membership found to renew.',
        'lifetime_title' => 'Lifetime membership',
        'lifetime_body' => 'Your membership never expires — no renewal is required.',
        'term_end_title' => 'Current term ends',
        'term_end_hint' => 'Your membership is valid until this date.',
        'days_left_title' => 'Days until expiry',
        'days_left_hint' => 'Renew before this date to stay active.',
        'expired' => 'Expired',
        'expired_days' => 'Expired :count day(s) ago',
        'upcoming_title' => 'Upcoming renewal invoice',
        'upcoming_body' => 'A renewal invoice has been issued for your next term.',
        'invoice_amount' => 'Amount',
        'invoice_due' => 'Due date',
        'invoice_due_tbc' => 'To be confirmed',
        'invoice_reference' => 'Reference',
        'invoice_status' => 'Status',
        'pay_now' => 'Pay now',
        'next_title' => 'Next renewal',
        'next_body' => 'Here is what your next renewal will look like. An invoice will be issued automatically as your term nears expiry.',
        'next_term_start' => 'Next term starts',
        'next_term_end' => 'Next term ends',
        'next_amount' => 'Renewal fee',
        'free' => 'Free',
        'not_invoiced_note' => 'No renewal invoice has been issued yet. You will be notified when one is ready to pay.',
    ],
];
