<?php

namespace Tests\Feature\Livewire\User\Invoices;

use App\Http\Middleware\CheckModuleEnabled;
use App\Livewire\User\Invoices\Index;
use App\Models\AppSetting;
use App\Models\Invoice;
use App\Models\Member;
use App\Models\Membership;
use App\Models\MembershipRequest;
use App\Models\MembershipType;
use App\Models\Payment;
use App\Models\PaymentMethod;
use App\Models\User;
use App\Support\Payments\MemberInvoiceState;
use App\Support\Settings\Settings;
use Stancl\Tenancy\Middleware\InitializeTenancyByDomainOrSubdomain;
use Stancl\Tenancy\Middleware\PreventAccessFromCentralDomains;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\TestCase;

/**
 * The two things the invoices rework has to keep true forever:
 *
 *   1. The status filter is a TAB BAR whose default tab is "Issued" — the
 *      actionable set. (Derived from the real Invoice::STATUS_* constants, so a
 *      new status becomes a tab without touching the component.)
 *
 *   2. The payment CTA is STATE-AWARE. The regression that matters, and the one
 *      that shipped: a member whose slip is already `pending_review` was still
 *      shown "Submit payment", on BOTH the list and the detail page. A second
 *      submit then blew up inside ManualSlipService ("A slip is already pending
 *      review for this invoice."). Every assertion below that says
 *      assertDontSee(submit_payment) is guarding that.
 *
 * WHY HTTP AND NOT Livewire::test(): these are full-page Livewire components and
 * Livewire::test() renders only the component FRAGMENT — it can never prove what
 * a member actually sees on the page. Same harness as MemberInvoicesRouteTest.
 */
class MemberInvoiceStateTest extends TestCase
{
    use RefreshDatabase;

    private string $submitLabel;

    private string $resubmitLabel;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutMiddleware([
            PreventAccessFromCentralDomains::class,
            InitializeTenancyByDomainOrSubdomain::class,
            CheckModuleEnabled::class,
        ]);

        AppSetting::query()->updateOrCreate(
            ['key' => 'modules.cms_pages'],
            ['value_bool' => true, 'value_string' => null, 'value_int' => null, 'value_json' => null]
        );
        Settings::flushCache();

        $this->seed(\Database\Seeders\PaymentMethodSeeder::class);

        $this->submitLabel = __('member_dashboard.invoices.submit_payment');
        $this->resubmitLabel = __('member_dashboard.invoices.resubmit_payment');
    }

    // ───────────────────────────── fixtures ─────────────────────────────

    private function approvedMember(User $user): Member
    {
        $type = MembershipType::factory()->create([
            'is_lifetime' => false,
            'period_months' => 12,
            'default_renewal_charge' => 3000,
        ]);

        $member = Member::factory()->create([
            'user_id' => $user->id,
            'membership_type_id' => $type->id,
            'is_lifetime' => false,
            'is_active' => true,
        ]);

        Membership::factory()->create([
            'member_id' => $member->id,
            'membership_type_id' => $type->id,
            'status' => 'active',
            'term_start' => now()->subMonths(6),
            'term_end' => now()->addMonths(6),
            'is_lifetime' => false,
            'grace_expires_at' => now()->addMonths(6)->endOfDay()->addDays(7),
        ]);

        MembershipRequest::factory()->create([
            'user_id' => $user->id,
            'membership_type_id' => $type->id,
            'status' => 'approved',
            'payment_status' => 'paid',
        ]);

        return $member->fresh();
    }

    /**
     * invoices.membership_request_id is NOT NULL in this schema, so an invoice
     * built from a member_id must still carry that member's request.
     */
    private function makeInvoice(Member $member, array $attributes = []): Invoice
    {
        return Invoice::query()->create(array_merge([
            'member_id' => $member->id,
            'membership_request_id' => MembershipRequest::query()->where('user_id', $member->user_id)->value('id'),
            'payment_method_id' => PaymentMethod::query()->value('id'),
            'amount_npr' => 1000,
            'status' => Invoice::STATUS_ISSUED,
            'invoice_type' => 'initial',
            'issued_at' => now(),
            'reference_no' => 'REF-'.uniqid(),
        ], $attributes));
    }

    private function makePayment(Invoice $invoice, string $status, array $attributes = []): Payment
    {
        // payments.submitted_by is NOT NULL — a slip always has an uploader.
        $submittedBy = $invoice->member?->user_id ?? $invoice->membershipRequest?->user_id;

        return $invoice->payments()->create(array_merge([
            'submitted_by' => $submittedBy,
            'payment_method_id' => $invoice->payment_method_id,
            'method' => Payment::METHOD_MANUAL_SLIP,
            'source' => Payment::SOURCE_MANUAL_SLIP,
            'amount_npr' => $invoice->amount_npr,
            'status' => $status,
            'review_channel' => 'manual',
            'slip_path' => 'payments/slips/'.$invoice->id.'/slip.png',
            'slip_original_name' => 'slip.png',
            'slip_mime' => 'image/png',
            'slip_size' => 1024,
            'submitted_at' => now()->subDay(),
        ], $attributes));
    }

    // ─────────────────────── 1. Tabs & default tab ──────────────────────

    public function test_the_tab_set_is_derived_from_the_real_invoice_status_constants(): void
    {
        // Not a hardcoded list: every Invoice::STATUS_* except the internal
        // `draft` must be a member-facing tab.
        $this->assertSame(
            [Invoice::STATUS_ISSUED, Invoice::STATUS_PAID, Invoice::STATUS_VOID],
            MemberInvoiceState::memberFacingInvoiceStatuses()
        );

        $this->assertNotContains(Invoice::STATUS_DRAFT, MemberInvoiceState::memberFacingInvoiceStatuses());
    }

    public function test_issued_is_the_default_tab_and_only_issued_invoices_are_listed(): void
    {
        $user = User::factory()->create(['is_member' => true]);
        $member = $this->approvedMember($user);

        $this->makeInvoice($member, ['status' => Invoice::STATUS_ISSUED, 'reference_no' => 'TAB-ISSUED']);
        $this->makeInvoice($member, ['status' => Invoice::STATUS_PAID, 'reference_no' => 'TAB-PAID', 'paid_at' => now()]);
        $this->makeInvoice($member, ['status' => Invoice::STATUS_VOID, 'reference_no' => 'TAB-VOID', 'voided_at' => now()]);

        $response = $this->actingAs($user, 'web')->get(route('dashboard.invoices.index'));

        $response->assertOk()
            ->assertSeeLivewire(Index::class)
            // The actionable tab is the landing tab…
            ->assertSee('TAB-ISSUED')
            // …and nothing else is listed under it.
            ->assertDontSee('TAB-PAID')
            ->assertDontSee('TAB-VOID');

        // It is a REAL tab bar, not a <select>: a tablist whose Issued tab is the
        // selected one. (This is markup only a full page render can prove.)
        $html = $response->getContent();
        $this->assertStringContainsString('role="tablist"', $html);
        $this->assertStringContainsString('id="invoice-tab-issued"', $html);
        $this->assertMatchesRegularExpression(
            '/id="invoice-tab-issued"[^>]*aria-selected="true"/s',
            $html,
            'The Issued tab must be the selected tab on first load.'
        );
        $this->assertMatchesRegularExpression(
            '/id="invoice-tab-paid"[^>]*aria-selected="false"/s',
            $html
        );
        // The old dropdown is gone.
        $this->assertStringNotContainsString('wire:model="status"', $html);
    }

    public function test_switching_tab_filters_the_rows(): void
    {
        $user = User::factory()->create(['is_member' => true]);
        $member = $this->approvedMember($user);

        $this->makeInvoice($member, ['status' => Invoice::STATUS_ISSUED, 'reference_no' => 'SWITCH-ISSUED']);
        $this->makeInvoice($member, ['status' => Invoice::STATUS_PAID, 'reference_no' => 'SWITCH-PAID', 'paid_at' => now()]);

        \Livewire\Livewire::actingAs($user, 'web')
            ->test(Index::class)
            ->assertSee('SWITCH-ISSUED')
            ->assertDontSee('SWITCH-PAID')
            ->call('selectStatus', Invoice::STATUS_PAID)
            ->assertSet('status', Invoice::STATUS_PAID)
            ->assertSee('SWITCH-PAID')
            ->assertDontSee('SWITCH-ISSUED')
            ->call('selectStatus', Index::TAB_ALL)
            ->assertSee('SWITCH-ISSUED')
            ->assertSee('SWITCH-PAID');
    }

    public function test_an_unknown_tab_key_is_rejected_and_never_reaches_the_query(): void
    {
        $user = User::factory()->create(['is_member' => true]);
        $member = $this->approvedMember($user);
        $this->makeInvoice($member, ['reference_no' => 'GUARD-001']);

        \Livewire\Livewire::actingAs($user, 'web')
            ->test(Index::class)
            ->call('selectStatus', 'nonsense')
            ->assertSet('status', Invoice::STATUS_ISSUED)
            ->assertSee('GUARD-001');
    }

    public function test_draft_invoices_are_not_shown_to_members_in_any_tab(): void
    {
        // A draft is an invoice the organization has NOT issued (RenewalService
        // pre-creates the next term's invoice as draft). Asking a member to pay it
        // would be wrong, so it is in no tab and in no count.
        $user = User::factory()->create(['is_member' => true]);
        $member = $this->approvedMember($user);

        $this->makeInvoice($member, ['status' => Invoice::STATUS_DRAFT, 'reference_no' => 'DRAFT-001', 'issued_at' => null]);

        \Livewire\Livewire::actingAs($user, 'web')
            ->test(Index::class)
            ->assertDontSee('DRAFT-001')
            ->call('selectStatus', Index::TAB_ALL)
            ->assertDontSee('DRAFT-001');
    }

    // ───────────────────── 2. The CTA state machine ─────────────────────

    public function test_state_machine_maps_the_real_columns(): void
    {
        // The pair (invoices.status, payments.status) → member state.
        $this->assertSame(MemberInvoiceState::NOT_SUBMITTED, MemberInvoiceState::resolve(Invoice::STATUS_ISSUED, null));
        $this->assertSame(MemberInvoiceState::UNDER_REVIEW, MemberInvoiceState::resolve(Invoice::STATUS_ISSUED, Payment::STATUS_PENDING_REVIEW));
        $this->assertSame(MemberInvoiceState::REJECTED, MemberInvoiceState::resolve(Invoice::STATUS_ISSUED, Payment::STATUS_FAILED));
        $this->assertSame(MemberInvoiceState::REJECTED, MemberInvoiceState::resolve(Invoice::STATUS_ISSUED, Payment::STATUS_REVERSED));
        $this->assertSame(MemberInvoiceState::SETTLED, MemberInvoiceState::resolve(Invoice::STATUS_PAID, Payment::STATUS_SUCCEEDED));
        $this->assertSame(MemberInvoiceState::VOIDED, MemberInvoiceState::resolve(Invoice::STATUS_VOID, null));
        $this->assertSame(MemberInvoiceState::SCHEDULED, MemberInvoiceState::resolve(Invoice::STATUS_DRAFT, null));

        // …and only the two payable states earn a CTA.
        $this->assertSame(MemberInvoiceState::CTA_SUBMIT, MemberInvoiceState::cta(MemberInvoiceState::NOT_SUBMITTED));
        $this->assertSame(MemberInvoiceState::CTA_RESUBMIT, MemberInvoiceState::cta(MemberInvoiceState::REJECTED));
        $this->assertSame(MemberInvoiceState::CTA_NONE, MemberInvoiceState::cta(MemberInvoiceState::UNDER_REVIEW));
        $this->assertSame(MemberInvoiceState::CTA_NONE, MemberInvoiceState::cta(MemberInvoiceState::SETTLED));
        $this->assertSame(MemberInvoiceState::CTA_NONE, MemberInvoiceState::cta(MemberInvoiceState::VOIDED));
        $this->assertSame(MemberInvoiceState::CTA_NONE, MemberInvoiceState::cta(MemberInvoiceState::SCHEDULED));
    }

    public function test_nothing_submitted_offers_submit_payment_on_both_surfaces(): void
    {
        $user = User::factory()->create(['is_member' => true]);
        $member = $this->approvedMember($user);
        $invoice = $this->makeInvoice($member, ['reference_no' => 'CTA-NEW']);

        $this->actingAs($user, 'web')
            ->get(route('dashboard.invoices.index'))
            ->assertOk()
            ->assertSeeText($this->submitLabel);

        $this->actingAs($user, 'web')
            ->get(route('dashboard.payments.show', $invoice->id))
            ->assertOk()
            ->assertSeeText($this->submitLabel)
            ->assertSeeText(__('member_dashboard.invoices.pay.upload_label'));
    }

    /**
     * ★ THE REGRESSION THAT MATTERS ★
     */
    public function test_a_slip_under_review_never_offers_submit_payment(): void
    {
        $user = User::factory()->create(['is_member' => true]);
        $member = $this->approvedMember($user);
        $invoice = $this->makeInvoice($member, ['reference_no' => 'CTA-REVIEW']);

        $this->makePayment($invoice, Payment::STATUS_PENDING_REVIEW);

        // LIST
        $list = $this->actingAs($user, 'web')->get(route('dashboard.invoices.index'));
        $list->assertOk()
            ->assertSee('CTA-REVIEW')
            ->assertSeeText(__('member_dashboard.invoices.state.under_review'))
            ->assertDontSeeText($this->submitLabel)
            ->assertDontSeeText($this->resubmitLabel);

        // DETAIL — the waiting treatment, no upload form, and a way to see the slip.
        $detail = $this->actingAs($user, 'web')->get(route('dashboard.payments.show', $invoice->id));
        $detail->assertOk()
            ->assertSeeText(__('member_dashboard.invoices.review.title'))
            ->assertSeeText(__('member_dashboard.invoices.view_slip'))
            ->assertDontSeeText($this->submitLabel)
            ->assertDontSeeText($this->resubmitLabel)
            ->assertDontSeeText(__('member_dashboard.invoices.pay.upload_label'));

        $this->assertStringNotContainsString('wire:model="manualSlip"', $detail->getContent());
    }

    public function test_a_rejected_slip_shows_the_reason_and_offers_a_resubmit(): void
    {
        $user = User::factory()->create(['is_member' => true]);
        $member = $this->approvedMember($user);
        $invoice = $this->makeInvoice($member, ['reference_no' => 'CTA-REJECTED']);

        $this->makePayment($invoice, Payment::STATUS_FAILED, [
            'reviewed_at' => now(),
            'review_notes' => 'The slip amount does not match the invoice.',
        ]);

        $this->actingAs($user, 'web')
            ->get(route('dashboard.invoices.index'))
            ->assertOk()
            ->assertSeeText(__('member_dashboard.invoices.state.rejected'))
            ->assertSeeText('The slip amount does not match the invoice.')
            ->assertSeeText($this->resubmitLabel)
            ->assertDontSeeText($this->submitLabel);

        $this->actingAs($user, 'web')
            ->get(route('dashboard.payments.show', $invoice->id))
            ->assertOk()
            ->assertSeeText(__('member_dashboard.invoices.rejected.title'))
            ->assertSeeText('The slip amount does not match the invoice.')
            ->assertSeeText($this->resubmitLabel)
            ->assertSeeText(__('member_dashboard.invoices.pay.upload_label'));
    }

    public function test_a_paid_invoice_shows_a_settled_state_and_no_payment_cta(): void
    {
        $user = User::factory()->create(['is_member' => true]);
        $member = $this->approvedMember($user);
        $invoice = $this->makeInvoice($member, [
            'reference_no' => 'CTA-PAID',
            'status' => Invoice::STATUS_PAID,
            'paid_at' => now(),
            'marked_paid_at' => now(),
        ]);

        $this->makePayment($invoice, Payment::STATUS_SUCCEEDED, ['reviewed_at' => now()]);

        \Livewire\Livewire::actingAs($user, 'web')
            ->test(Index::class)
            ->call('selectStatus', Invoice::STATUS_PAID)
            ->assertSee('CTA-PAID')
            ->assertDontSee($this->submitLabel)
            ->assertDontSee($this->resubmitLabel);

        $this->actingAs($user, 'web')
            ->get(route('dashboard.payments.show', $invoice->id))
            ->assertOk()
            ->assertSeeText(__('member_dashboard.invoices.settled.title'))
            ->assertSeeText(__('member_dashboard.invoices.view_slip'))
            ->assertDontSeeText($this->submitLabel)
            ->assertDontSeeText($this->resubmitLabel)
            ->assertDontSeeText(__('member_dashboard.invoices.pay.upload_label'));
    }

    public function test_a_voided_invoice_offers_no_payment_cta(): void
    {
        $user = User::factory()->create(['is_member' => true]);
        $member = $this->approvedMember($user);
        $invoice = $this->makeInvoice($member, [
            'reference_no' => 'CTA-VOID',
            'status' => Invoice::STATUS_VOID,
            'voided_at' => now(),
            'voided_reason' => 'Issued to the wrong member.',
        ]);

        $this->actingAs($user, 'web')
            ->get(route('dashboard.payments.show', $invoice->id))
            ->assertOk()
            ->assertSeeText(__('member_dashboard.invoices.voided.title'))
            ->assertSeeText('Issued to the wrong member.')
            ->assertDontSeeText($this->submitLabel)
            ->assertDontSeeText($this->resubmitLabel)
            ->assertDontSeeText(__('member_dashboard.invoices.pay.upload_label'));
    }

    /**
     * The server must refuse what the UI refuses: a member holding a stale tab
     * (opened before their slip landed) must not be able to POST a second slip.
     */
    public function test_the_server_refuses_a_second_slip_while_one_is_under_review(): void
    {
        $user = User::factory()->create(['is_member' => true]);
        $member = $this->approvedMember($user);
        $invoice = $this->makeInvoice($member, ['reference_no' => 'CTA-RACE']);

        $this->makePayment($invoice, Payment::STATUS_PENDING_REVIEW);

        \Livewire\Livewire::actingAs($user, 'web')
            ->test(\App\Livewire\User\Invoices\Show::class, ['invoice' => $invoice->fresh()])
            ->set('manualSlip', \Illuminate\Http\UploadedFile::fake()->image('second-slip.png'))
            ->call('submitManualSlip')
            ->assertHasErrors('manualSlip');

        $this->assertSame(1, $invoice->payments()->count(), 'A second payment row must not have been created.');
    }

    // ───────────────── 3. The list and the detail agree ─────────────────

    public function test_every_state_reads_the_same_on_the_list_and_on_the_detail_page(): void
    {
        $user = User::factory()->create(['is_member' => true]);
        $member = $this->approvedMember($user);

        $cases = [
            MemberInvoiceState::NOT_SUBMITTED => $this->makeInvoice($member, ['reference_no' => 'AGREE-NEW']),
            MemberInvoiceState::UNDER_REVIEW => tap($this->makeInvoice($member, ['reference_no' => 'AGREE-REVIEW']), fn ($i) => $this->makePayment($i, Payment::STATUS_PENDING_REVIEW)),
            MemberInvoiceState::REJECTED => tap($this->makeInvoice($member, ['reference_no' => 'AGREE-REJECTED']), fn ($i) => $this->makePayment($i, Payment::STATUS_FAILED, ['review_notes' => 'Blurry slip.'])),
            MemberInvoiceState::SETTLED => tap($this->makeInvoice($member, [
                'reference_no' => 'AGREE-PAID',
                'status' => Invoice::STATUS_PAID,
                'paid_at' => now(),
            ]), fn ($i) => $this->makePayment($i, Payment::STATUS_SUCCEEDED)),
            MemberInvoiceState::VOIDED => $this->makeInvoice($member, [
                'reference_no' => 'AGREE-VOID',
                'status' => Invoice::STATUS_VOID,
                'voided_at' => now(),
            ]),
        ];

        foreach ($cases as $expectedState => $invoice) {
            $this->assertSame(
                $expectedState,
                MemberInvoiceState::for($invoice->fresh('payments')),
                "Invoice {$invoice->reference_no} did not resolve to {$expectedState}."
            );

            // The detail page shows THAT state's badge label, and no other.
            $detail = $this->actingAs($user, 'web')->get(route('dashboard.payments.show', $invoice->id));
            $detail->assertOk()->assertSeeText(__('member_dashboard.invoices.state.'.$expectedState));
        }

        // …and the "All" tab shows every one of them.
        \Livewire\Livewire::actingAs($user, 'web')
            ->test(Index::class)
            ->call('selectStatus', Index::TAB_ALL)
            ->assertSee('AGREE-NEW')
            ->assertSee('AGREE-REVIEW')
            ->assertSee('AGREE-REJECTED')
            ->assertSee('AGREE-PAID')
            ->assertSee('AGREE-VOID');
    }

    // ─────────────────────────── 4. Bilingual ───────────────────────────

    public function test_every_new_string_exists_in_both_en_and_ne(): void
    {
        // A missing `ne` key is a bug: Laravel silently echoes the key itself.
        $flatten = function (array $array, string $prefix = '') use (&$flatten): array {
            $keys = [];
            foreach ($array as $key => $value) {
                $path = $prefix === '' ? (string) $key : $prefix.'.'.$key;
                if (is_array($value)) {
                    $keys = array_merge($keys, $flatten($value, $path));
                } else {
                    $keys[] = $path;
                }
            }

            return $keys;
        };

        $en = $flatten(require lang_path('en/member_dashboard.php'));
        $ne = $flatten(require lang_path('ne/member_dashboard.php'));

        $missing = array_values(array_diff($en, $ne));

        $this->assertSame([], $missing, 'Nepali translations are missing for: '.implode(', ', $missing));
    }
}
