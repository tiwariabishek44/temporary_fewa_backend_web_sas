<?php

namespace App\Http\Controllers\Api\V1\Fundraiser;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\Fundraiser\StoreFrDonationRequest;
use App\Http\Requests\Api\V1\Fundraiser\StoreFrGuestDonationRequest;
use App\Http\Requests\Api\V1\Fundraiser\StoreFrGuestSlipRequest;
use App\Http\Requests\Api\V1\Fundraiser\StoreFrSlipRequest;
use App\Models\File;
use App\Models\FrCampaign;
use App\Models\FrDonation;
use App\Models\FrPayment;
use App\Models\PaymentMethodAccount;
use App\Services\Fundraiser\FundraiserDonationService;
use App\Services\Fundraiser\FundraiserSlipService;
use App\Support\Api\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;

class ApiFrDonationController extends Controller
{
    public function __construct(
        private readonly FundraiserDonationService $donationService,
        private readonly FundraiserSlipService $slipService,
    ) {}

    /**
     * Create a donation, optionally submitting the bank-transfer slip in the
     * SAME request (multipart/form-data with `slip_file`).
     *
     * Two shapes, one endpoint:
     *
     *  - WITHOUT `slip_file` — unchanged from before: a donation is created and
     *    returned on its own. This is a hard backward-compatibility guarantee:
     *    the shipped mobile app still runs the old three-call flow
     *    (POST /files → POST /donate → POST /slip) and must keep working.
     *
     *  - WITH `slip_file` — donation + slip in one round trip, wrapped in a
     *    transaction. Previously a failure on the third call left the donor
     *    holding an orphaned `pending_payment` donation with no way to attach a
     *    slip to it; now either both rows land or neither does. The response
     *    carries BOTH `data.donation` and `data.payment`.
     *
     * ValidationException from either service is deliberately NOT caught: the
     * transaction rolls back on the way out and bootstrap/app.php renders it as
     * a 422 VALIDATION_ERROR envelope, so the failure shape is identical on the
     * slip and no-slip paths.
     */
    public function store(StoreFrDonationRequest $request, FrCampaign $frCampaign): JsonResponse
    {
        $user = $request->user();
        $validated = $request->validated();
        $slipFile = $request->file('slip_file');

        // Donation-only: return BEFORE touching payment_method_account_id.
        // createDonation() never reads that field — it is consumed solely when a
        // slip is attached — so validating it here would 422 a perfectly good
        // JSON donate for a value that is then discarded. That is a live
        // outage for any campaign whose fr_campaign_payment_methods pivot is
        // unpopulated, in exchange for nothing.
        if (! $slipFile instanceof UploadedFile) {
            $donation = $this->donationService->createDonation($frCampaign, $validated, $user);

            return ApiResponse::success([
                'donation' => $this->transformDonation($donation),
            ], [], 201);
        }

        $account = null;
        if (! empty($validated['payment_method_account_id'])) {
            $account = $this->resolveCampaignAccount(
                $frCampaign,
                (int) $validated['payment_method_account_id'],
            );

            if (! $account) {
                return $this->invalidAccountResponse();
            }
        }

        /** @var array{0: FrDonation, 1: FrPayment} $result */
        $result = DB::transaction(function () use ($frCampaign, $validated, $user, $slipFile, $account): array {
            $donation = $this->donationService->createDonation($frCampaign, $validated, $user);
            $payment = $this->slipService->submitSlip($donation, $slipFile, $user->id, $account);

            return [$donation, $payment];
        });

        [$donation, $payment] = $result;

        return ApiResponse::success([
            'donation' => $this->transformDonation($donation),
            'payment' => $this->transformPayment($payment),
        ], [], 201);
    }

    public function storeGuest(StoreFrGuestDonationRequest $request, FrCampaign $frCampaign): JsonResponse
    {
        $donation = $this->donationService->createDonation($frCampaign, $request->validated());

        return ApiResponse::success([
            'donation' => $this->transformDonation($donation),
        ], [], 201);
    }

    public function submitSlip(StoreFrSlipRequest $request, FrDonation $frDonation): JsonResponse
    {
        $user = $request->user();
        $validated = $request->validated();

        // Ownership must FAIL CLOSED on a null owner. The previous guard read
        //     if ($frDonation->user_id && $frDonation->user_id !== $user->id)
        // whose leading truthiness test short-circuits the whole condition for a
        // GUEST donation (user_id === null) — so any authenticated user could
        // attach a slip to any guest donation. A direct comparison denies that.
        // Both sides are cast because user_id arrives from the DB driver as a
        // string under some configurations, and a strict !== against an int id
        // would silently deny the genuine owner.
        if ((int) $frDonation->user_id !== (int) $user->getAuthIdentifier()) {
            return ApiResponse::error('FORBIDDEN', 'You cannot submit a slip for this donation.', [], 403);
        }

        // Owner-scope the slip file. `exists:files,id` in the FormRequest only
        // proves the row exists — a bare File::findOrFail() therefore let any
        // user submit ANY tenant file, including another member's private
        // upload, as their slip. Same guard, same envelope as
        // Api\V1\Payments\PaymentController::submitSlip().
        //
        // The `collection` constraint goes BEYOND that sibling, deliberately.
        // Owner-scoping alone still lets a member bind their OWN
        // member_document / adr_report / accounting_receipt as a slip, and the
        // reviewing admin's read is authorized through the DONATION — so a
        // fundraiser clerk would end up reading a file governed by
        // membership.documents.review / adr.reports.view / accounting.view.
        // PrivateFileDownloadController refuses that on the way out; this
        // refuses it on the way in, so the poisoned row is never written.
        //
        // Backward compatibility was checked, not assumed. `collection` is
        // client-supplied at POST /api/v1/files with no server constraint, so a
        // shipped client sending some other label would break here. None does:
        // this endpoint's only client-side callers are FundraiserRepository::
        // submitSlip() in the six Flutter apps, reached solely from
        // DonateCubit::submitSlip(), and NOTHING calls that cubit method — there
        // is no fundraiser slip-upload call site in any app (the payments flow
        // uploads with collection 'payment_slip', but it targets the membership
        // endpoint, not this one). The one-call donate path and the public web
        // form both go through FundraiserSlipService, which sets
        // collection='fundraiser_slip' itself.
        $file = File::query()
            ->where('id', $validated['slip_file_id'])
            ->where('scope', 'private')
            ->where('collection', 'fundraiser_slip')
            ->where('owner_user_id', $user->getAuthIdentifier())
            ->first();

        if (! $file) {
            return ApiResponse::error('VALIDATION_ERROR', __('Selected slip file is invalid.'), [
                'slip_file_id' => [__('Selected slip file is invalid.')],
            ], 422);
        }

        $account = null;
        if (! empty($validated['payment_method_account_id'])) {
            $account = $this->resolveCampaignAccount(
                $frDonation->campaign,
                (int) $validated['payment_method_account_id'],
            );

            if (! $account) {
                return $this->invalidAccountResponse();
            }
        }

        $payment = $this->slipService->submitSlip($frDonation, $file, $user->id, $account);

        return ApiResponse::success([
            'payment' => $this->transformPayment($payment),
        ], [], 201);
    }

    public function submitSlipGuest(StoreFrGuestSlipRequest $request, FrDonation $frDonation): JsonResponse
    {
        $validated = $request->validated();

        // This PUBLIC endpoint must refuse a donation that BELONGS TO A USER.
        //
        // Without this, the email guard below is not an ownership proof at all:
        // FundraiserDonationService::createDonation() stores
        // `'donor_email' => $data['donor_email'] ?? $user?->email`, so an
        // AUTHENTICATED donation carries the donor's OWN email. Any registered
        // member could therefore create a donation, satisfy hash_equals against
        // their own address, and reach the file handling below on a donation
        // whose user_id is themselves — which the private-file resolver then
        // treats as owner-readable. That closed the loop into a tenant-wide
        // private-file read. An owned donation has an authenticated path
        // (submitSlip); it has no business being actionable from here.
        if ($frDonation->user_id !== null) {
            return ApiResponse::error('FORBIDDEN', 'This donation must be updated from the authenticated endpoint.', [], 403);
        }

        // `donor_email` is REQUIRED by StoreFrGuestSlipRequest, so this guard
        // can no longer be skipped by omitting the field (which is exactly what
        // the previous `isset()` form allowed against enumerable, date-ordered
        // reference numbers). A donation with a null donor_email can never be
        // matched here and is therefore closed to the guest path entirely.
        if ($frDonation->donor_email === null
            || ! hash_equals((string) $frDonation->donor_email, (string) $validated['donor_email'])) {
            return ApiResponse::error('FORBIDDEN', 'Email does not match donation record.', [], 403);
        }

        // Owner-scope the file even here. A bare findOrFail() on a public route
        // let an anonymous caller name ANY file row in the tenant — member
        // documents, ADR medical reports, membership slips — and have it
        // recorded as this donation's slip (readable by the reviewing admin,
        // and previously by the attacker).
        //
        // The scoping rule below reduces the reachable set to files that a
        // guest flow could actually have produced. There is no anonymous
        // upload: POST /api/v1/files is auth:sanctum, so it ALWAYS stamps a
        // non-null owner_user_id. The only writer of an unowned private slip is
        // FundraiserSlipService itself, on the public web donate form, which
        // sets collection='fundraiser_slip' and owner_user_id=null. Requiring
        // exactly that triple means a registered user's file can never be
        // referenced from here, because their uploads always carry an owner.
        $file = File::query()
            ->where('id', $validated['slip_file_id'])
            ->where('scope', 'private')
            ->where('collection', 'fundraiser_slip')
            ->whereNull('owner_user_id')
            ->first();

        if (! $file) {
            return ApiResponse::error('VALIDATION_ERROR', __('Selected slip file is invalid.'), [
                'slip_file_id' => [__('Selected slip file is invalid.')],
            ], 422);
        }

        $account = null;
        if (! empty($validated['payment_method_account_id'])) {
            $account = $this->resolveCampaignAccount(
                $frDonation->campaign,
                (int) $validated['payment_method_account_id'],
            );

            if (! $account) {
                return $this->invalidAccountResponse();
            }
        }

        $payment = $this->slipService->submitSlip($frDonation, $file, null, $account);

        return ApiResponse::success([
            'payment' => $this->transformPayment($payment),
        ], [], 201);
    }

    public function status(Request $request, FrDonation $frDonation): JsonResponse
    {
        $locale = $request->query('lang', 'en');
        $frDonation->load('campaign');

        return ApiResponse::success([
            'donation' => [
                'reference_no' => $frDonation->reference_no,
                'amount_npr' => (float) $frDonation->amount_npr,
                'status' => $frDonation->status,
                'campaign_title' => $frDonation->campaign?->localizedTitle($locale),
                'submitted_at' => $frDonation->created_at->toIso8601String(),
            ],
        ]);
    }

    public function myDonations(Request $request): JsonResponse
    {
        $user = $request->user();
        $locale = $request->query('lang', 'en');
        $pageSize = min((int) $request->query('page_size', 15), 50);

        $donations = FrDonation::where('user_id', $user->id)
            ->with('campaign')
            ->orderByDesc('created_at')
            ->cursorPaginate($pageSize);

        $items = $donations->map(fn (FrDonation $d) => [
            'id' => $d->id,
            'reference_no' => $d->reference_no,
            'campaign_title' => $d->campaign?->localizedTitle($locale),
            'amount_npr' => (float) $d->amount_npr,
            'status' => $d->status,
            'donated_at' => $d->created_at->toIso8601String(),
        ]);

        return ApiResponse::paginated(
            ['items' => $items->values()->all()],
            $donations,
            ['page_size' => $pageSize]
        );
    }

    public function show(Request $request, FrDonation $frDonation): JsonResponse
    {
        $user = $request->user();

        if ((int) $frDonation->user_id !== (int) $user->getAuthIdentifier()) {
            return ApiResponse::error('FORBIDDEN', 'You cannot view this donation.', [], 403);
        }

        $frDonation->load(['campaign', 'tier', 'payments']);

        return ApiResponse::success([
            'donation' => $this->transformDonationDetail($frDonation, $request->query('lang', 'en')),
        ]);
    }

    /**
     * Resolve a payment-method account the donor claims to have paid into,
     * REJECTING anything that is not a live option for this campaign.
     *
     * A bare PaymentMethodAccount::find() accepted any account id in the tenant
     * — including a retired one, or one belonging to a payment method that was
     * never offered on this campaign — and stamped it onto the payment, so the
     * reviewer reconciled against the wrong bank account. Mirrors the account
     * validation in Api\V1\Payments\PaymentController::submitSlip(); the
     * campaign link is the `fr_campaign_payment_methods` pivot
     * (FrCampaign::paymentMethods()).
     *
     * Returns null when the account is missing, inactive, or off-campaign — the
     * caller turns that into a 422. Fails closed on a null campaign.
     */
    private function resolveCampaignAccount(?FrCampaign $campaign, int $accountId): ?PaymentMethodAccount
    {
        if (! $campaign) {
            return null;
        }

        return PaymentMethodAccount::query()
            ->where('id', $accountId)
            ->where('is_active', true)
            ->whereIn(
                'payment_method_id',
                $campaign->paymentMethods()->select('payment_methods.id')
            )
            ->first();
    }

    private function invalidAccountResponse(): JsonResponse
    {
        return ApiResponse::error(
            'PAYMENT_METHOD_ACCOUNT_INVALID',
            __('Selected payment instructions are not available.'),
            ['payment_method_account_id' => [__('Selected payment instructions are not available.')]],
            422
        );
    }

    private function transformPayment(FrPayment $payment): array
    {
        return [
            'id' => $payment->id,
            'status' => $payment->status,
            'submitted_at' => $payment->submitted_at?->toIso8601String(),
        ];
    }

    private function transformDonation(FrDonation $donation): array
    {
        return [
            'id' => $donation->id,
            'reference_no' => $donation->reference_no,
            'amount_npr' => (float) $donation->amount_npr,
            'status' => $donation->status,
        ];
    }

    private function transformDonationDetail(FrDonation $donation, string $locale): array
    {
        return [
            'id' => $donation->id,
            'reference_no' => $donation->reference_no,
            'campaign_title' => $donation->campaign?->localizedTitle($locale),
            'tier_label' => $donation->tier?->localizedLabel($locale),
            'amount_npr' => (float) $donation->amount_npr,
            'status' => $donation->status,
            'message' => $donation->message,
            'is_anonymous' => $donation->is_anonymous,
            'donated_at' => $donation->created_at->toIso8601String(),
            'payments' => $donation->payments->map(fn ($p) => [
                'id' => $p->id,
                'status' => $p->status,
                'submitted_at' => $p->submitted_at?->toIso8601String(),
                'reviewed_at' => $p->reviewed_at?->toIso8601String(),
                'review_notes' => $p->review_notes,
            ])->values()->all(),
        ];
    }
}
