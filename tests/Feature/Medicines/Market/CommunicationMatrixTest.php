<?php

namespace Tests\Feature\Medicines\Market;

use App\Models\AppSetting;
use App\Models\NcdaBusinessCategory;
use App\Services\Medicines\CommunicationResolver;
use App\Services\Medicines\MedicineCatalogSettings;
use App\Support\Medicines\TradeRole;
use App\Support\Settings\Settings;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;

/**
 * §7.4 — who may message whom across the trade hierarchy. The existing chat system
 * is the transport; this resolver gates it.
 */
class CommunicationMatrixTest extends MarketTestCase
{
    /**
     * The §7.4 default matrix, cell by cell — all 16 sender×recipient pairs.
     *
     * @return array<string, array{string, string, bool}>
     */
    public static function defaultMatrixProvider(): array
    {
        $expected = [
            TradeRole::MANUFACTURER => [
                TradeRole::MANUFACTURER => false, TradeRole::IMPORTER => true,
                TradeRole::WHOLESALER => true, TradeRole::RETAILER => false,
            ],
            TradeRole::IMPORTER => [
                TradeRole::MANUFACTURER => true, TradeRole::IMPORTER => false,
                TradeRole::WHOLESALER => true, TradeRole::RETAILER => false,
            ],
            TradeRole::WHOLESALER => [
                TradeRole::MANUFACTURER => false, TradeRole::IMPORTER => true,
                TradeRole::WHOLESALER => false, TradeRole::RETAILER => true,
            ],
            TradeRole::RETAILER => [
                TradeRole::MANUFACTURER => true, TradeRole::IMPORTER => true,
                TradeRole::WHOLESALER => true, TradeRole::RETAILER => false,
            ],
        ];

        $cases = [];

        foreach ($expected as $sender => $recipients) {
            foreach ($recipients as $recipient => $allowed) {
                $cases["{$sender} → {$recipient} = ".($allowed ? 'yes' : 'no')] = [$sender, $recipient, $allowed];
            }
        }

        return $cases;
    }

    #[Test]
    #[DataProvider('defaultMatrixProvider')]
    public function the_default_communication_matrix_holds(string $sender, string $recipient, bool $allowed): void
    {
        $this->seedNcdaTradeRoles();

        $from = $this->ncdaBusiness($sender);
        $to = $this->ncdaBusiness($recipient, $this->nonMemberUser());

        $this->assertSame(
            $allowed,
            $this->communication()->canMessage($from, $to),
            "default matrix: {$sender} → {$recipient}",
        );
    }

    /**
     * The matrix is ASYMMETRIC by design and independently editable in both
     * directions — a Retailer may cold-message a Manufacturer, but not vice versa.
     * A symmetric implementation would pass a sloppier test; this one pins it.
     */
    #[Test]
    public function the_matrix_is_asymmetric(): void
    {
        $this->seedNcdaTradeRoles();

        $manufacturer = $this->ncdaBusiness(TradeRole::MANUFACTURER);
        $retailer = $this->ncdaBusiness(TradeRole::RETAILER, $this->nonMemberUser());

        $this->assertTrue($this->communication()->canMessage($retailer, $manufacturer));
        $this->assertFalse($this->communication()->canMessage($manufacturer, $retailer));
    }

    #[Test]
    public function settings_override_the_defaults_in_one_direction_only(): void
    {
        $this->seedNcdaTradeRoles();

        $this->communication()->setMatrix([
            TradeRole::MANUFACTURER => [TradeRole::RETAILER => true],
        ]);

        $manufacturer = $this->ncdaBusiness(TradeRole::MANUFACTURER);
        $retailer = $this->ncdaBusiness(TradeRole::RETAILER, $this->nonMemberUser());

        $this->assertTrue($this->communication()->canMessage($manufacturer, $retailer));

        // The other cells of that row are NOT blanked by the partial write.
        $importer = $this->ncdaBusiness(TradeRole::IMPORTER, $this->nonMemberUser());
        $this->assertTrue($this->communication()->canMessage($manufacturer, $importer));
    }

    #[Test]
    public function a_business_without_a_category_may_message_nobody(): void
    {
        $this->seedNcdaTradeRoles();

        $user = $this->nonMemberUser();
        \App\Models\NcdaBusinessListing::factory()->create([
            'user_id' => $user->id, 'category_id' => null, 'status' => 'active',
            'province_id' => null, 'district_id' => null, 'local_level_id' => null,
        ]);

        $uncategorised = $this->businesses()->forUser($user->id);
        $retailer = $this->ncdaBusiness(TradeRole::RETAILER, $this->nonMemberUser());

        $this->assertFalse($this->communication()->canMessage($uncategorised, $retailer));
        $this->assertFalse($this->communication()->canMessage($retailer, $uncategorised));
    }

    #[Test]
    public function a_null_party_may_never_message(): void
    {
        $this->seedNcdaTradeRoles();
        $retailer = $this->ncdaBusiness(TradeRole::RETAILER);

        $this->assertFalse($this->communication()->canMessage(null, $retailer));
        $this->assertFalse($this->communication()->canMessage($retailer, null));
        $this->assertFalse($this->communication()->canMessage(null, null));
    }

    #[Test]
    public function a_pending_listing_may_not_message(): void
    {
        $this->seedNcdaTradeRoles();

        $pending = $this->ncdaBusiness(TradeRole::RETAILER, status: 'pending');
        $manufacturer = $this->ncdaBusiness(TradeRole::MANUFACTURER, $this->nonMemberUser());

        $this->assertFalse($this->communication()->canMessage($pending, $manufacturer));
        $this->assertFalse($this->communication()->canMessage($manufacturer, $pending));
    }

    #[Test]
    public function allowed_recipients_lists_the_categories_a_sender_may_contact(): void
    {
        $this->seedNcdaTradeRoles();
        $wholesaler = $this->ncdaBusiness(TradeRole::WHOLESALER);

        $allowed = $this->communication()->allowedRecipientsFor($wholesaler);

        sort($allowed);
        $this->assertSame([TradeRole::IMPORTER, TradeRole::RETAILER], $allowed);
    }

    /**
     * Spec A.2: "the communication matrix diagonal is forced false". setMatrix()
     * persisted whatever it was handed, so `{"retailer":{"retailer":true}}` opened
     * retailer→retailer.
     *
     * Forced in the READER, deliberately: a write-side guard only protects rows that
     * went through the writer, and `app_settings` rows get hand-edited and restored
     * from backups. Foundation forces it on write; both together is the point.
     */
    #[Test]
    public function the_diagonal_is_forced_false_even_when_a_settings_row_opens_it(): void
    {
        $this->seedNcdaTradeRoles();

        $this->communication()->setMatrix([
            TradeRole::RETAILER => [TradeRole::RETAILER => true],
        ]);

        $retailerA = $this->ncdaBusiness(TradeRole::RETAILER);
        $retailerB = $this->ncdaBusiness(TradeRole::RETAILER, $this->nonMemberUser());

        $this->assertFalse(
            $this->communication()->canMessage($retailerA, $retailerB),
            'a category may never cold-message its own category, whatever the stored matrix says',
        );

        $this->assertNotContains(
            TradeRole::RETAILER,
            $this->communication()->allowedRecipientsFor($retailerA),
        );

        // The same-LISTING allowance is NOT the diagonal and still stands: that is
        // one account looking at itself on two surfaces, not a trade relationship.
        $this->assertTrue($this->communication()->canMessage($retailerA, $retailerA));
    }

    /** Written straight into app_settings — the read path must hold on rows the writer never saw. */
    #[Test]
    public function the_diagonal_is_forced_false_on_a_row_written_behind_the_writers_back(): void
    {
        $this->seedNcdaTradeRoles();

        AppSetting::updateValue(CommunicationResolver::KEY_COMMUNICATION, [
            'value_json' => [
                TradeRole::MANUFACTURER => [TradeRole::MANUFACTURER => true],
            ],
        ]);
        Settings::flushCache();

        $a = $this->ncdaBusiness(TradeRole::MANUFACTURER);
        $b = $this->ncdaBusiness(TradeRole::MANUFACTURER, $this->nonMemberUser());

        $this->assertFalse($this->communication()->canMessage($a, $b));
        $this->assertFalse($this->communication()->matrix()[TradeRole::MANUFACTURER][TradeRole::MANUFACTURER]);
    }

    /**
     * Spec A.2: "`others` and any unknown slug are denied every capability AND EVERY
     * MESSAGE ROUTE". Both directions — they may not send, and nobody may
     * cold-message them.
     *
     * UNKNOWN is the operative word, and it means a slug naming no ACTIVE category in
     * the directory — one that never existed, or one an admin has since deactivated.
     * An admin-added category that really exists is NOT unknown; see
     * an_active_optional_category_can_be_granted_message_routes() below.
     *
     * Written through AppSetting directly (not setMatrix) on purpose: the invariant has
     * to hold at the READ path, because a write-side guard only ever protects the rows
     * that went through it.
     */
    #[Test]
    public function others_and_unknown_categories_are_denied_every_message_route(): void
    {
        $this->seedNcdaTradeRoles();

        AppSetting::updateValue(CommunicationResolver::KEY_COMMUNICATION, [
            'value_json' => [
                TradeRole::OTHERS => [TradeRole::RETAILER => true, TradeRole::MANUFACTURER => true],
                'totally-made-up-role' => [TradeRole::WHOLESALER => true],
                TradeRole::RETAILER => [TradeRole::OTHERS => true, 'totally-made-up-role' => true],
            ],
        ]);
        Settings::flushCache();

        $others = $this->ncdaBusiness(TradeRole::OTHERS);
        $retailer = $this->ncdaBusiness(TradeRole::RETAILER, $this->nonMemberUser());

        // `others` may not send…
        $this->assertFalse($this->communication()->canMessage($others, $retailer));
        $this->assertSame([], $this->communication()->allowedRecipientsFor($others));

        // …and may not be sent to.
        $this->assertFalse($this->communication()->canMessage($retailer, $others));
        $this->assertNotContains(TradeRole::OTHERS, $this->communication()->allowedRecipientsFor($retailer));

        // A slug naming NO category at all is denied in both directions, whatever the
        // stored row says: never a sender, never a recipient.
        //
        // The reader expresses that deny by DROPPING the slug rather than listing it
        // as present-and-false (same as CapabilityResolver::matrix() since both were
        // collapsed onto MedicineCatalogSettings). Absent and false are the same
        // answer — every consumer reads through `?? false` — so assert the drop AND
        // the effective gate, which is what actually protects anything.
        $matrix = $this->communication()->matrix();
        $this->assertArrayNotHasKey('totally-made-up-role', $matrix);
        $this->assertArrayNotHasKey('totally-made-up-role', $matrix[TradeRole::RETAILER]);
        $this->assertFalse($matrix['totally-made-up-role'][TradeRole::WHOLESALER] ?? false);
        $this->assertFalse($matrix[TradeRole::RETAILER]['totally-made-up-role'] ?? false);
        $this->assertNotContains('totally-made-up-role', $this->communication()->allowedRecipientsFor($retailer));
    }

    /**
     * A category that WAS active and granted, then deactivated: every route drops the
     * moment it leaves the directory. This is the realistic shape of a stale
     * `app_settings` row — the matrix outlives the categories it names.
     */
    #[Test]
    public function a_deactivated_category_loses_every_message_route(): void
    {
        $this->seedNcdaTradeRoles();

        // The category must EXIST before it can be granted a route. Since Wave 2's
        // §5.5 collapse, setMatrix() delegates to the single writer, which drops
        // grants naming a slug that backs no active category — so granting `courier`
        // before creating it would persist nothing. That ordering is also the only
        // realistic one: the Settings tab draws a row for a category, and an admin
        // cannot tick a checkbox that was never rendered.
        $courier = $this->ncdaBusiness('courier');
        $wholesaler = $this->ncdaBusiness(TradeRole::WHOLESALER, $this->nonMemberUser());

        // The grantable-slug gate is memoised per request; these rows were created
        // after the container booted, so drop the memo or the writer answers from
        // the set it read before `courier` existed (see MarketTestCase::setCapabilities).
        MedicineCatalogSettings::flushCategoryCache();

        $this->communication()->setMatrix([
            'courier' => [TradeRole::WHOLESALER => true],
            TradeRole::WHOLESALER => ['courier' => true],
        ]);
        Settings::flushCache();

        $this->assertTrue($this->communication()->canMessage($courier, $wholesaler));
        $this->assertTrue($this->communication()->canMessage($wholesaler, $courier));

        NcdaBusinessCategory::query()->where('slug', 'courier')->update(['is_active' => false]);

        $this->assertFalse(
            $this->communication()->canMessage($courier, $wholesaler),
            'a deactivated category may no longer send',
        );
        $this->assertFalse(
            $this->communication()->canMessage($wholesaler, $courier),
            'a deactivated category may no longer be sent to',
        );
        $this->assertSame([], $this->communication()->allowedRecipientsFor($courier));
    }

    /**
     * §7.1: the matrix rows are the four fixed categories "+ any optional ones", and the
     * Settings tab draws LIVE CHECKBOXES for the optional ones. So an ACTIVE admin-added
     * category CAN be granted routes — a reader that denied every non-fixed slug would
     * ship a screen an admin ticks, saves, and watches redraw ticked while it silently
     * never works.
     *
     * Deny-by-DEFAULT, not deny-always.
     */
    #[Test]
    public function an_active_optional_category_can_be_granted_message_routes(): void
    {
        $this->seedNcdaTradeRoles();

        $courier = $this->ncdaBusiness('courier');
        $wholesaler = $this->ncdaBusiness(TradeRole::WHOLESALER, $this->nonMemberUser());

        // Granted nothing until settings say so.
        $this->assertFalse($this->communication()->canMessage($courier, $wholesaler));

        $this->communication()->setMatrix([
            'courier' => [TradeRole::WHOLESALER => true, 'courier' => true],
            TradeRole::WHOLESALER => ['courier' => true],
        ]);
        Settings::flushCache();

        $this->assertTrue($this->communication()->canMessage($courier, $wholesaler));
        $this->assertTrue($this->communication()->canMessage($wholesaler, $courier));
        $this->assertContains(TradeRole::WHOLESALER, $this->communication()->allowedRecipientsFor($courier));

        // …and the DIAGONAL is still forced false for an optional sender, not merely for
        // the fixed roles: no category may cold-message itself, whatever the row says.
        $this->assertFalse($this->communication()->matrix()['courier']['courier']);

        $anotherCourier = $this->ncdaBusiness('courier', $this->nonMemberUser());
        $this->assertFalse($this->communication()->canMessage($courier, $anotherCourier));
    }

    // ─────────────────────────── §5.5 — one writer, one shape ───────────────────────────

    /**
     * THE §5.5 REGRESSION TEST. CommunicationResolver::setMatrix() and
     * MedicineCatalogSettings::saveCommunication() are two writers of ONE row, and
     * before Wave 2 they persisted DIFFERENT SHAPES: setMatrix() applied no diagonal
     * forcing and no grantable-slug filter, saveCommunication() applied both.
     *
     * Nothing failed open — both READERS force the invariants regardless — so the
     * damage was subtler: a setMatrix() write left a non-grantable grant sitting in
     * `app_settings` that the reader ignored and SettingsPanel::$staleGrants then
     * reported as a phantom "stale grant", an alarm about a row no admin wrote and
     * none could act on.
     *
     * So this asserts on the RAW PERSISTED JSON, not on what the readers return —
     * reading through the readers is exactly what made the divergence invisible for
     * a whole wave.
     */
    #[Test]
    public function both_communication_writers_persist_an_identical_shape(): void
    {
        $this->seedNcdaTradeRoles();

        // Hostile in both directions the writers are supposed to normalise: a set
        // diagonal, and grants to/from slugs that may hold none.
        $hostile = [
            TradeRole::MANUFACTURER => [
                TradeRole::MANUFACTURER => true,   // the diagonal — must be forced off
                TradeRole::IMPORTER => true,
                TradeRole::OTHERS => true,         // the orphan bucket — must be dropped
            ],
            TradeRole::OTHERS => [TradeRole::RETAILER => true],   // must be dropped
            'totally-made-up-role' => [TradeRole::WHOLESALER => true], // must be dropped
        ];

        app(CommunicationResolver::class)->setMatrix($hostile);
        Settings::flushCache();
        $viaResolver = AppSetting::query()->where('key', MedicineCatalogSettings::KEY_COMMUNICATION)->value('value_json');

        MedicineCatalogSettings::saveCommunication($hostile);
        Settings::flushCache();
        $viaSettings = AppSetting::query()->where('key', MedicineCatalogSettings::KEY_COMMUNICATION)->value('value_json');

        $this->assertSame(
            $viaSettings,
            $viaResolver,
            'the two writers of medicines.communication must persist byte-identical JSON',
        );

        // And the shape is the NORMALISED one, not merely a matching pair of
        // un-normalised rows: the diagonal is off and no non-grantable slug survives.
        $this->assertFalse($viaResolver[TradeRole::MANUFACTURER][TradeRole::MANUFACTURER]);
        $this->assertTrue($viaResolver[TradeRole::MANUFACTURER][TradeRole::IMPORTER]);
        $this->assertArrayNotHasKey(TradeRole::OTHERS, $viaResolver);
        $this->assertArrayNotHasKey('totally-made-up-role', $viaResolver);
        $this->assertArrayNotHasKey(TradeRole::OTHERS, $viaResolver[TradeRole::MANUFACTURER]);
    }

    /**
     * The duplicate constant is gone: the resolver's key must BE the settings key,
     * not a second literal that can drift from it.
     */
    #[Test]
    public function the_resolver_key_is_the_settings_key(): void
    {
        $this->assertSame(
            MedicineCatalogSettings::KEY_COMMUNICATION,
            CommunicationResolver::KEY_COMMUNICATION,
        );
    }

    /**
     * A setMatrix() write must no longer raise a phantom stale-grant warning — that
     * was the user-visible symptom of the two shapes.
     */
    #[Test]
    public function a_resolver_write_leaves_no_phantom_stale_grant(): void
    {
        $this->seedNcdaTradeRoles();

        app(CommunicationResolver::class)->setMatrix([
            TradeRole::MANUFACTURER => [TradeRole::IMPORTER => true, TradeRole::OTHERS => true],
        ]);
        Settings::flushCache();

        $this->assertNotContains(
            TradeRole::OTHERS,
            MedicineCatalogSettings::nonGrantableStoredSlugs(),
            'setMatrix() must filter non-grantable slugs, not persist them for the reader to warn about',
        );
    }
}
