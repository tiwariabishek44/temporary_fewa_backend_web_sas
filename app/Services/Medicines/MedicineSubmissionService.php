<?php

namespace App\Services\Medicines;

use App\Events\Medicines\MedicineApproved;
use App\Events\Medicines\MedicineRejected;
use App\Events\Medicines\MedicineSubmitted;
use App\Models\AdminUser;
use App\Models\Medicine;
use App\Models\MedicineCatalogAuditLog;
use App\Models\MedicinePrice;
use App\Models\PriceTier;
use App\Models\Unit;
use App\Services\Medicines\Exceptions\CapabilityDeniedException;
use App\Services\Medicines\Exceptions\MedicineSubmissionException;
use App\Support\Availability\BusinessRef;
use App\Support\Availability\BusinessSourceResolver;
use App\Support\Medicines\MedicineCapability;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Member-driven brand contribution.
 *
 * Reuses the moderation skeleton this codebase already repeats four times
 * (ListingService, ProductListingService, AvailabilitySubmissionService,
 * NcdaBusinessDirectory\ListingService):
 *
 *   owner submits (own user_id) -> row starts `pending` -> this service
 *   approves/rejects -> an audit-log row is written on EVERY transition ->
 *   a Submitted/Approved/Rejected event fires -> a listener notifies.
 *
 * Three things are specific to the medicine catalog:
 *
 *  1. **MRP is compulsory.** A member submission without a non-null MRP price
 *     row is rejected (ValidationException on `prices`). This is deliberately
 *     NOT a DB NOT NULL constraint — admin quick-add drafts legitimately have
 *     no prices at all, and legacy rows migrated off `pack_sizes` carry a unit
 *     and a qty but no price.
 *
 *  2. **The contributor is resolved through BusinessSourceResolver**, never by
 *     hardcoding a table. NCDA runs a FORK of the business directory
 *     (`ncda_business_listings`); the generic `business_listings` is a different
 *     table. This is exactly why ProductListing — which binds only to the
 *     generic table — cannot be reused here.
 *
 *  3. **Every write is gated on the §7.1 capability matrix** through
 *     CapabilityResolver, and every publish/queue decision comes from the §7.2
 *     moderation policy through the same resolver. Both were missing until
 *     Wave 2, and each failure was silent in its own direction:
 *
 *       · no gate at all — a Wholesaler or Retailer, whose matrix row says
 *         `submit_medicines: false`, could submit brands anyway;
 *       · a SPLIT-BRAIN on moderation — this service defined and read its own
 *         `medicines.submissions.auto_approve`, which nothing ever wrote, while
 *         the Settings tab wrote `medicines.moderation.brand_submissions`, which
 *         nothing ever read. The admin's "publish instantly" toggle rendered,
 *         saved, and did nothing; submissions queued forever.
 *
 *     The lesson both share: a settings getter with no caller is not a dormant
 *     feature, it is a bug that looks like a feature. Route every read through
 *     the resolver, and never add a second key that decides the same thing.
 */
class MedicineSubmissionService
{
    public function __construct(private readonly CapabilityResolver $capabilities) {}

    /**
     * A business submits a new brand.
     *
     * @param  string  $businessSource  'ncda_business_listings' | 'business_listings'
     * @param  array<string, mixed>  $attributes  name, strength, generic_id, company_id,
     *                                            description?, prices[]
     *
     * @throws MedicineSubmissionException when the caller owns no listing on that source
     * @throws CapabilityDeniedException when the business's trade role may not submit
     * @throws ValidationException on a bad payload (incl. missing MRP)
     */
    public function submitForOwner(int $userId, string $businessSource, array $attributes): Medicine
    {
        $business = $this->resolveBusiness($userId, $businessSource);

        $this->assertMaySubmit($business);

        $data = $this->validateSubmission($attributes);
        $prices = $this->normalizePrices($attributes['prices'] ?? []);
        $this->assertMrpPresent($prices);

        $autoApprove = $this->autoApproves($business);

        $medicine = DB::transaction(function () use ($data, $prices, $business, $businessSource, $userId, $autoApprove): Medicine {
            $medicine = Medicine::query()->create([
                'name' => $data['name'],
                'slug' => $this->uniqueSlug($data['name'], null),
                'strength' => $data['strength'],
                'description' => $data['description'] ?? null,
                'company_id' => $data['company_id'],
                // ?? null — with require_generic_on_submission OFF the key is
                // absent from the validated set entirely, not merely null.
                'generic_id' => $data['generic_id'] ?? null,
                'is_active' => true,
                'status' => $autoApprove ? Medicine::STATUS_PUBLISHED : Medicine::STATUS_PENDING,
                'source' => Medicine::SOURCE_MEMBER,
                'created_by_business_id' => $business->id,
                'created_by_business_source' => $businessSource,
                'submitted_at' => now(),
                'approved_at' => $autoApprove ? now() : null,
            ]);

            $this->syncPrices($medicine, $prices);

            $this->log($medicine, MedicineCatalogAuditLog::ACTOR_MEMBER, $userId, MedicineCatalogAuditLog::ACTION_SUBMITTED, [
                'business_source' => $businessSource,
                'business_id' => $business->id,
            ]);

            if ($autoApprove) {
                $this->log($medicine, MedicineCatalogAuditLog::ACTOR_SYSTEM, null, MedicineCatalogAuditLog::ACTION_APPROVED, [
                    'auto' => true,
                ]);
            }

            return $medicine;
        });

        $fresh = $medicine->fresh(['prices.tier', 'prices.unit']);

        $autoApprove
            ? MedicineApproved::dispatch($fresh)
            : MedicineSubmitted::dispatch($fresh);

        return $fresh;
    }

    /**
     * A business edits its own brand while it is pending or rejected.
     *
     * A PUBLISHED member brand is NOT silently editable back into the catalog:
     * the edit re-enters the queue (unless auto-approve is on), matching
     * ProductListingService's behaviour for a listing that is not yet active.
     * A published brand's edit stays live and is audit-logged, so a price
     * correction does not pull the product off the shelf.
     *
     * @param  array<string, mixed>  $attributes
     *
     * @throws MedicineSubmissionException when the brand carries no contributing business
     * @throws CapabilityDeniedException when the business's trade role may not submit
     * @throws ValidationException
     */
    public function updateByOwner(Medicine $medicine, int $userId, array $attributes): Medicine
    {
        $business = $this->resolveBusinessForBrand($medicine, $userId);

        // OWNERSHIP first — "is this even your brand?" is narrower than "may your
        // role submit?", and a manufacturer editing a RIVAL manufacturer's brand
        // passes the capability gate every time.
        $this->assertOwnsBrand($business, $medicine);

        // The gate is re-evaluated on EVERY edit, not inherited from the original
        // submission: the capability matrix is live settings, so a role whose
        // `submit_medicines` an admin has since revoked must lose the ability to
        // keep editing its back-catalogue. Gating only submitForOwner() would make
        // the edit path a standing detour around the matrix.
        $this->assertMaySubmit($business);

        $data = $this->validateSubmission($attributes);
        $prices = $this->normalizePrices($attributes['prices'] ?? []);
        $this->assertMrpPresent($prices);

        $wasPublished = $medicine->isPublished();
        $autoApprove = $this->autoApproves($business);

        DB::transaction(function () use ($medicine, $data, $prices, $userId, $wasPublished, $autoApprove): void {
            $medicine->update([
                'name' => $data['name'],
                'slug' => $medicine->name === $data['name']
                    ? $medicine->slug
                    : $this->uniqueSlug($data['name'], $medicine->id),
                'strength' => $data['strength'],
                'description' => $data['description'] ?? null,
                'company_id' => $data['company_id'],
                // ?? null — with require_generic_on_submission OFF the key is
                // absent from the validated set entirely, not merely null.
                'generic_id' => $data['generic_id'] ?? null,
            ]);

            $this->syncPrices($medicine, $prices);

            if ($wasPublished) {
                $this->log($medicine, MedicineCatalogAuditLog::ACTOR_MEMBER, $userId, MedicineCatalogAuditLog::ACTION_EDITED);

                return;
            }

            $medicine->update([
                'status' => $autoApprove ? Medicine::STATUS_PUBLISHED : Medicine::STATUS_PENDING,
                'submitted_at' => now(),
                'approved_at' => $autoApprove ? now() : null,
                'rejected_at' => null,
                'rejected_by' => null,
                'reject_reason' => null,
            ]);

            $this->log($medicine, MedicineCatalogAuditLog::ACTOR_MEMBER, $userId, MedicineCatalogAuditLog::ACTION_SUBMITTED);
        });

        $fresh = $medicine->fresh(['prices.tier', 'prices.unit']);

        if (! $wasPublished) {
            $autoApprove
                ? MedicineApproved::dispatch($fresh)
                : MedicineSubmitted::dispatch($fresh);
        }

        return $fresh;
    }

    /** Admin moderation: publish a pending brand. */
    public function approve(Medicine $medicine, AdminUser $admin): Medicine
    {
        DB::transaction(function () use ($medicine, $admin): void {
            $medicine->update([
                'status' => Medicine::STATUS_PUBLISHED,
                'is_active' => true,
                'approved_at' => now(),
                'approved_by' => $admin->id,
                'rejected_at' => null,
                'rejected_by' => null,
                'reject_reason' => null,
            ]);

            $this->log($medicine, MedicineCatalogAuditLog::ACTOR_ADMIN, $admin->id, MedicineCatalogAuditLog::ACTION_APPROVED);
        });

        $fresh = $medicine->fresh(['prices.tier', 'prices.unit']);
        MedicineApproved::dispatch($fresh);

        return $fresh;
    }

    /** Admin moderation: reject a pending brand with a reason. */
    public function reject(Medicine $medicine, AdminUser $admin, string $reason): Medicine
    {
        DB::transaction(function () use ($medicine, $admin, $reason): void {
            $medicine->update([
                'status' => Medicine::STATUS_REJECTED,
                'rejected_at' => now(),
                'rejected_by' => $admin->id,
                'reject_reason' => $reason,
                'approved_at' => null,
                'approved_by' => null,
            ]);

            $this->log($medicine, MedicineCatalogAuditLog::ACTOR_ADMIN, $admin->id, MedicineCatalogAuditLog::ACTION_REJECTED, [
                'reason' => $reason,
            ]);
        });

        $fresh = $medicine->fresh();
        MedicineRejected::dispatch($fresh, $reason);

        return $fresh;
    }

    /**
     * Replace the brand's price rows with the given set.
     *
     * @param  list<array{tier_id: int, unit_id: int, qty: ?int, price_npr: ?string}>  $prices
     */
    private function syncPrices(Medicine $medicine, array $prices): void
    {
        $medicine->prices()->delete();

        foreach ($prices as $price) {
            MedicinePrice::query()->create([
                'medicine_id' => $medicine->id,
                'tier_id' => $price['tier_id'],
                'unit_id' => $price['unit_id'],
                'qty' => $price['qty'],
                'price_npr' => $price['price_npr'],
            ]);
        }
    }

    /**
     * §5.4 — required on member submission: name, strength (and an MRP price row,
     * checked separately so the error lands on `prices`).
     *
     * `generic_id` is required or not per the `require_generic_on_submission`
     * setting (§5.3 / §7.5) — it was hardcoded `required` here, which made the
     * admin's toggle inert. Note the two halves are independent: turning the
     * setting OFF makes the field OPTIONAL, it does NOT make it unvalidated. A
     * generic_id that IS supplied must still name a real generic, or the toggle
     * would quietly double as a way to write a dangling FK.
     *
     * @param  array<string, mixed>  $attributes
     * @return array<string, mixed>
     *
     * @throws ValidationException
     */
    private function validateSubmission(array $attributes): array
    {
        $generic = MedicineCatalogSettings::requireGenericOnSubmission()
            ? ['required']
            : ['nullable'];

        return validator($attributes, [
            'name' => ['required', 'string', 'max:255'],
            'strength' => ['required', 'string', 'max:100'],
            'generic_id' => [...$generic, 'integer', 'exists:generics,id'],
            'company_id' => ['required', 'integer', 'exists:companies,id'],
            'description' => ['nullable', 'string'],
        ])->validate();
    }

    /**
     * Accept price rows keyed either by `tier_id` or by the tier `key`
     * ('mrp', 'retail', …) — the API and the admin form each produce one of
     * those and neither should have to know the tier's surrogate id.
     *
     * @return list<array{tier_id: int, unit_id: int, qty: ?int, price_npr: ?string}>
     *
     * @throws ValidationException
     */
    private function normalizePrices(mixed $prices): array
    {
        if (! is_array($prices)) {
            throw ValidationException::withMessages([
                'prices' => ['Prices must be a list of tier rows.'],
            ]);
        }

        $tiersByKey = PriceTier::query()->pluck('id', 'key');
        $tiersById = PriceTier::query()->pluck('key', 'id');

        $normalized = [];
        $seenTiers = [];

        foreach (array_values($prices) as $index => $row) {
            if (! is_array($row)) {
                throw ValidationException::withMessages([
                    "prices.{$index}" => ['Each price must be an object.'],
                ]);
            }

            $tierId = null;

            if (isset($row['tier_id']) && $tiersById->has((int) $row['tier_id'])) {
                $tierId = (int) $row['tier_id'];
            } elseif (isset($row['tier']) && $tiersByKey->has((string) $row['tier'])) {
                $tierId = (int) $tiersByKey[(string) $row['tier']];
            }

            if ($tierId === null) {
                throw ValidationException::withMessages([
                    "prices.{$index}.tier" => ['Unknown price tier.'],
                ]);
            }

            // unique(medicine_id, tier_id) — reject the duplicate here with a
            // usable message rather than letting MySQL raise a 23000.
            if (isset($seenTiers[$tierId])) {
                throw ValidationException::withMessages([
                    "prices.{$index}.tier" => ['This price tier is listed twice.'],
                ]);
            }

            $seenTiers[$tierId] = true;

            $unitId = isset($row['unit_id']) ? (int) $row['unit_id'] : 0;

            if ($unitId <= 0 || ! Unit::query()->whereKey($unitId)->exists()) {
                throw ValidationException::withMessages([
                    "prices.{$index}.unit_id" => ['A valid unit is required for each price.'],
                ]);
            }

            $qty = $row['qty'] ?? null;
            $qty = ($qty === null || $qty === '') ? null : (int) $qty;

            if ($qty !== null && $qty < 1) {
                throw ValidationException::withMessages([
                    "prices.{$index}.qty" => ['Quantity must be at least 1.'],
                ]);
            }

            $price = $row['price_npr'] ?? null;
            $price = ($price === null || $price === '') ? null : (string) $price;

            if ($price !== null && (! is_numeric($price) || (float) $price < 0)) {
                throw ValidationException::withMessages([
                    "prices.{$index}.price_npr" => ['Price must be a non-negative number.'],
                ]);
            }

            $normalized[] = [
                'tier_id' => $tierId,
                'unit_id' => $unitId,
                'qty' => $qty,
                'price_npr' => $price,
            ];
        }

        return $normalized;
    }

    /**
     * MRP is the ONE compulsory tier on a member submission (§5.3). A row whose
     * `price_npr` is null does not count — the point of MRP is the number.
     *
     * @param  list<array{tier_id: int, unit_id: int, qty: ?int, price_npr: ?string}>  $prices
     *
     * @throws ValidationException
     */
    private function assertMrpPresent(array $prices): void
    {
        $mrpTierId = PriceTier::mrpId();

        foreach ($prices as $price) {
            if ($price['tier_id'] === $mrpTierId && $price['price_npr'] !== null) {
                return;
            }
        }

        throw ValidationException::withMessages([
            'prices' => ['An MRP price is required.'],
        ]);
    }

    /**
     * §5.2 — THE WRITE GATE. Every path that creates or mutates a member brand
     * passes through here before touching the database.
     *
     * Deliberately CapabilityResolver, not MedicineCatalogSettings::can(). The
     * slug-level API answers "may this category submit?", which is necessary but
     * not sufficient. The resolver adds two guards it structurally cannot express:
     *
     *   1. the listing must EXIST and be APPROVED (CapabilityResolver:83) —
     *      otherwise the catalog becomes a way to bypass the directory's own
     *      moderation queue;
     *   2. the category is checked against the business's OWN directory source
     *      (`mayHoldGrants($slug, $source)`, :91). NCDA runs the
     *      `ncda_business_listings` FORK; `business_listings` is a DIFFERENT table
     *      in which the same slug is a different row. Asking "does ANY directory
     *      know this slug?" is not the same question, and on the only tenant that
     *      has this module it is the wrong one.
     *
     * @throws CapabilityDeniedException
     */
    private function assertMaySubmit(?BusinessRef $business): void
    {
        if (! $this->capabilities->allows($business, MedicineCapability::SUBMIT_MEDICINES)) {
            throw CapabilityDeniedException::for(MedicineCapability::SUBMIT_MEDICINES);
        }
    }

    /**
     * THE OWNERSHIP GATE — `updateByOwner` must mean what its name says.
     *
     * The capability matrix answers "may a MANUFACTURER edit brands?", never "may
     * THIS manufacturer edit THIS brand?". Without this, Manufacturer A could edit
     * Manufacturer B's brand and pass every other gate on the way in: A has an
     * approved listing, A's role holds `submit_medicines`, A's category is
     * grantable. Each guard says yes, and the composition is still an IDOR —
     * because none of them was ever asked about ownership.
     *
     * Enforced HERE, in the service, rather than in a policy or a route gate. A
     * route gate is routinely the ONLY guard behind it (see the /admin/medicines
     * incident, and MedicineClaimPolicy — which implements exactly this check and
     * currently has ZERO callers), and Wave 4 may add more than one caller for this
     * method. A guard that lives where the write happens cannot be forgotten by the
     * next caller.
     *
     * Compares the (id, source) PAIR, never the id alone. There are deliberately no
     * foreign keys on business references because NCDA runs the
     * `ncda_business_listings` fork: id 7 is a DIFFERENT business in each table, so
     * an id-only check would let the owner of listing 7 in one directory mutate
     * listing 7's brands in the other. Same reasoning, same shape as
     * MedicineClaimPolicy::ownsClaimingBusiness().
     *
     * Note the SOURCE half is currently a tautology on this path and is kept
     * deliberately: resolveBusinessForBrand() resolves the caller against the
     * BRAND's own source, and the adapter stamps `source: $this->key()`, so the two
     * cannot differ here — the cross-directory attack is already refused one step
     * earlier, by a caller having no listing on the brand's source at all. It stays
     * because the pair is the invariant, not the id: it costs one comparison, it
     * documents what "same business" means in a schema with no FKs to enforce it,
     * and it fails closed if a future caller ever resolves the ref by another route.
     *
     * @throws CapabilityDeniedException
     */
    private function assertOwnsBrand(BusinessRef $business, Medicine $medicine): void
    {
        $owns = $business->id === (int) $medicine->created_by_business_id
            && $business->source === (string) $medicine->created_by_business_source;

        if (! $owns) {
            throw CapabilityDeniedException::notTheOwner();
        }
    }

    /**
     * §5.1 — does this submission publish on the spot, or queue?
     *
     * Reads the ONE key an admin can actually write:
     * `medicines.moderation.brand_submissions`, via the resolver. Before Wave 2
     * this service defined and read its own `medicines.submissions.auto_approve`
     * — a key NOTHING wrote — so the Settings toggle was inert and every member
     * brand queued forever regardless of what the admin ticked. The orphan key is
     * gone; do not reintroduce a second source of truth for this decision.
     */
    private function autoApproves(?BusinessRef $business): bool
    {
        return $this->capabilities->autoApproves($business, MedicineCapability::SUBMIT_MEDICINES);
    }

    /**
     * The caller's business for an EXISTING brand, resolved on the brand's OWN
     * source rather than a caller-supplied one.
     *
     * Source-awareness matters more here than anywhere: BusinessSourceResolver::for()
     * falls back to the GENERIC directory for any key it does not recognise, so a
     * null/unknown source would silently resolve against `business_listings` — the
     * wrong table on the only tenant that runs this module, and a gate evaluated
     * against the wrong directory is a gate that fails OPEN. An admin-entered brand
     * (no contributing business) is refused outright rather than resolved.
     *
     * @throws MedicineSubmissionException
     */
    private function resolveBusinessForBrand(Medicine $medicine, int $userId): BusinessRef
    {
        $source = $medicine->created_by_business_source;

        if ($source === null || $medicine->created_by_business_id === null) {
            throw new MedicineSubmissionException(
                'This brand has no contributing business and cannot be edited by a member.'
            );
        }

        return $this->resolveBusiness($userId, $source);
    }

    /**
     * Resolve the caller's business across the directory fork. Never hardcode a
     * table here — see class docblock.
     *
     * @throws MedicineSubmissionException
     */
    private function resolveBusiness(int $userId, string $businessSource): BusinessRef
    {
        $ref = app(BusinessSourceResolver::class)
            ->for($businessSource)
            ->forUser($userId);

        if ($ref === null) {
            throw new MedicineSubmissionException(
                'Submitter has no approved business listing on the "'.$businessSource.'" source.'
            );
        }

        return $ref;
    }

    /** @param  array<string, mixed>  $meta */
    private function log(Medicine $medicine, string $actorType, ?int $actorId, string $action, array $meta = []): void
    {
        MedicineCatalogAuditLog::query()->create([
            'subject_type' => MedicineCatalogAuditLog::SUBJECT_MEDICINE,
            'subject_id' => $medicine->id,
            'actor_type' => $actorType,
            'actor_id' => $actorId,
            'action' => $action,
            'meta' => $meta === [] ? null : $meta,
        ]);
    }

    private function uniqueSlug(string $name, ?int $ignoreId): string
    {
        $base = Str::slug($name) ?: 'medicine';
        $slug = $base;
        $i = 1;

        while (Medicine::withTrashed()
            ->where('slug', $slug)
            ->when($ignoreId, fn ($q) => $q->where('id', '!=', $ignoreId))
            ->exists()
        ) {
            $slug = $base.'-'.(++$i);
        }

        return $slug;
    }
}
