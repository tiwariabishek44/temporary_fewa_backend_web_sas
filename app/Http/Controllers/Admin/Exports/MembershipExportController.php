<?php

namespace App\Http\Controllers\Admin\Exports;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Support\Address\AddressConfig;
use App\Support\Membership\MemberRosterQuery;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Streaming CSV exports for the membership roster + registered-users tabs.
 *
 * These row sets are the largest in the app, so the export MUST NOT run inside a
 * Livewire action: Livewire 3's SupportFileDownloads base64-buffers any file
 * response an action returns into the AJAX payload → OOM on big tenants. The
 * Livewire tables therefore redirect() here, and the CSV streams straight through
 * PHP-FPM off a cursor() (one row in memory at a time).
 *
 * Auth/authz is enforced by the route: it sits behind auth:admin and the same
 * `membership.members.manage` permission that gates the MembershipPage host the
 * tables live on. Filters arrive as query params that mirror each table's own
 * filter DSL exactly, so the exported set matches what the admin is looking at.
 */
class MembershipExportController extends Controller
{
    /**
     * Members roster CSV — mirror of App\Livewire\Admin\Membership\MemberTable::export().
     */
    public function members(Request $request): StreamedResponse
    {
        $filters = [
            'search' => $request->query('search'),
            'status' => $request->query('status'),
            'membership_type' => $request->filled('membership_type') ? (int) $request->query('membership_type') : null,
            'expiring_in' => $request->query('expiring_in'),
            'account_status' => $request->query('account_status'),
        ];

        $filename = 'members-'.now()->format('Ymd-His').'.csv';

        // The address columns exist ONLY when the tenant has address capture on, so
        // a tenant without the feature gets a BYTE-IDENTICAL CSV. Read once, outside
        // the row loop, so the header and every data row never disagree mid-file.
        $withAddresses = app(AddressConfig::class)->enabled();

        $callback = function () use ($filters, $withAddresses): void {
            $handle = fopen('php://output', 'w');

            $header = [
                'Member Code',
                'Member Name',
                'Email',
                'Membership Type',
                'Status',
                'Term Start',
                'Term End',
                'Invoices',
                'Documents Status',
            ];

            if ($withAddresses) {
                $header = [
                    ...$header,
                    'Permanent Address',
                    'Permanent Country',
                    'Permanent District',
                    'Temporary Address',
                    'Temporary Country',
                ];
            }

            fputcsv($handle, $header);

            $query = MemberRosterQuery::build($filters);

            if ($withAddresses) {
                // One extra query for the whole export, not one per row.
                $query->with(['permanentAddress.district', 'temporaryAddress']);
            }

            $query->cursor()
                ->each(function ($member) use ($handle, $withAddresses): void {
                    $term = $member->currentMembershipTerm;

                    $docStatus = $member->documents_pending
                        ? 'Pending (Import)'
                        : ($member->hasMissingDocuments() ? 'Missing' : 'Complete');

                    $row = [
                        $member->member_code ?? '',
                        $member->user?->name ?? '',
                        $member->user?->email ?? '',
                        $member->membershipType?->name_en ?? '',
                        $term?->status ?? 'pending',
                        optional($term?->term_start)?->format('Y-m-d'),
                        optional($term?->term_end)?->format('Y-m-d'),
                        $term?->invoices?->count() ?? 0,
                        $docStatus,
                    ];

                    if ($withAddresses) {
                        $permanent = $member->permanentAddress;
                        $temporary = $member->temporaryAddress;

                        $row = [
                            ...$row,
                            $permanent?->formatted ?? '',
                            $permanent?->country_code ?? '',
                            $permanent?->district?->name_en ?? '',
                            $temporary?->formatted ?? '',
                            $temporary?->country_code ?? '',
                        ];
                    }

                    fputcsv($handle, $row);
                });

            fclose($handle);
        };

        return response()->streamDownload($callback, $filename, [
            'Content-Type' => 'text/csv',
        ]);
    }

    /**
     * Registered (non-member) users CSV — mirror of
     * App\Livewire\Admin\Membership\RegisteredUserTable::export() + buildQuery().
     */
    public function registeredUsers(Request $request): StreamedResponse
    {
        $search = (string) $request->query('search', '');
        $applicationStatus = $request->query('application_status');

        $filename = 'registered-users-'.now()->format('Ymd-His').'.csv';

        $callback = function () use ($search, $applicationStatus): void {
            $handle = fopen('php://output', 'w');

            fputcsv($handle, [
                'Name',
                'Email',
                'Phone',
                'Registered At',
                'Application Status',
                'Last Login',
            ]);

            User::query()
                ->where('is_member', false)
                ->when($search !== '', function ($query) use ($search): void {
                    $query->where(function ($q) use ($search): void {
                        $q->where('name', 'like', "%{$search}%")
                            ->orWhere('email', 'like', "%{$search}%")
                            ->orWhere('phone', 'like', "%{$search}%");
                    });
                })
                ->when($applicationStatus === 'never_applied', function ($query): void {
                    $query->whereNull('membership_application_status');
                })
                ->when($applicationStatus && $applicationStatus !== 'never_applied', function ($query) use ($applicationStatus): void {
                    $query->where('membership_application_status', $applicationStatus);
                })
                ->latest('registered_at')
                ->cursor()
                ->each(function (User $user) use ($handle): void {
                    fputcsv($handle, [
                        $user->name,
                        $user->email,
                        $user->phone ?? '',
                        $user->registered_at?->format('Y-m-d H:i') ?? $user->created_at?->format('Y-m-d H:i'),
                        $user->membership_application_status ?? 'never_applied',
                        $user->last_login_at?->format('Y-m-d H:i') ?? '',
                    ]);
                });

            fclose($handle);
        };

        return response()->streamDownload($callback, $filename, [
            'Content-Type' => 'text/csv',
        ]);
    }
}
