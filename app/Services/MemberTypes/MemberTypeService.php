<?php

namespace App\Services\MemberTypes;

use App\Models\AppSetting;
use App\Models\Member;
use App\Models\MemberType;
use App\Models\MembershipType;
use App\Support\Settings\Settings;
use Illuminate\Support\Str;

/**
 * Member-type identity CRUD. Runs against the ACTIVE tenant connection —
 * every caller wraps invocations in `$tenant->run(...)`, so this service never
 * initializes tenancy itself.
 *
 * Scope (Wave 1A-A): the identity columns of a member TYPE.
 * Wave 1A-C1 adds the registration-mode backing membership-type orchestration:
 * `resolveMembershipTypeId()` (create-or-link the membership_type) and
 * `applyTypesAwareSettings()` (flip membership.has_types / default_type_id).
 * Field-schema builders and registration field/document management remain
 * separate later tasks.
 */
class MemberTypeService
{
    /**
     * Resolve the membership_type_id a registration member type should point at.
     *
     * Two paths:
     *   - "link": $attrs['id'] references an existing membership_type — returned
     *     as-is (existence is the caller's responsibility / validated upstream).
     *   - "create": $attrs carries the create columns (code_numeric, name_en, …);
     *     a fresh MembershipType is created with order_index = max + 10 (mirrors
     *     TypeForm) and its new id is returned.
     *
     * Runs in the active tenant connection — membership_types lives in the tenant
     * DB. This is the single writer for the backing membership type.
     *
     * @param  array<string, mixed>  $attrs
     */
    public function resolveMembershipTypeId(array $attrs): int
    {
        if (($attrs['source'] ?? 'link') === 'link') {
            return (int) $attrs['id'];
        }

        $type = MembershipType::create([
            'code_numeric' => $attrs['code_numeric'],
            'name_en' => $attrs['name_en'],
            'name_ne' => $attrs['name_ne'] ?? null,
            'default_renewal_charge' => $attrs['default_renewal_charge'] ?? 0,
            // Registration fee (new-member first-term price). Falls back to the
            // renewal charge when not supplied, matching the column backfill.
            'registration_fee' => $attrs['registration_fee'] ?? ($attrs['default_renewal_charge'] ?? 0),
            'period_months' => $attrs['period_months'] ?? 12,
            'payment_mode' => $attrs['payment_mode'] ?? 'paid',
            'auto_approve' => (bool) ($attrs['auto_approve'] ?? false),
            'is_lifetime' => (bool) ($attrs['is_lifetime'] ?? false),
            'is_active' => true,
            'order_index' => (int) MembershipType::max('order_index') + 10,
        ]);

        return (int) $type->id;
    }

    /**
     * Ensure the membership "types-aware" settings are switched on once a
     * registration member type is backed by a valid membership_type:
     *   - membership.has_types → true (only flipped when not already true).
     *   - membership.default_type_id → $membershipTypeId, but ONLY when it is
     *     currently unset (an operator's existing default is never clobbered).
     *
     * Idempotent and silent: re-running with the settings already in place is a
     * no-op. Runs in the active tenant connection (app_settings is a tenant
     * table); flushes the per-tenant Settings cache after writing.
     */
    public function applyTypesAwareSettings(int $membershipTypeId, ?int $actorId = null): void
    {
        // Read committed DB state, not a possibly-stale per-tenant cache snapshot
        // populated earlier in this request — the create() above does not touch
        // settings, but other code in the request might have warmed Settings::all().
        Settings::flushCache();

        $changed = false;

        if (! Settings::membershipHasTypes()) {
            AppSetting::updateValue('membership.has_types', ['value_bool' => true], $actorId);
            $changed = true;
        }

        if (Settings::defaultMembershipTypeId() === null) {
            AppSetting::updateValue('membership.default_type_id', ['value_int' => $membershipTypeId], $actorId);
            $changed = true;
        }

        if ($changed) {
            Settings::flushCache();
        }
    }

    /**
     * Create a member type, auto-deriving a unique kebab slug from name_en and
     * defaulting order_index to (max + 10) when not supplied.
     *
     * @param  array<string, mixed>  $attrs
     */
    public function create(array $attrs): MemberType
    {
        $attrs['slug'] = $this->uniqueSlug((string) ($attrs['name_en'] ?? ''));

        if (! isset($attrs['order_index']) || $attrs['order_index'] === null) {
            $attrs['order_index'] = (int) MemberType::max('order_index') + 10;
        }

        return MemberType::create($attrs);
    }

    /**
     * Update a member type's identity columns. The slug is NOT re-derived — it
     * is a stable public identifier once created.
     *
     * @param  array<string, mixed>  $attrs
     */
    public function update(MemberType $type, array $attrs): MemberType
    {
        unset($attrs['slug']);

        $type->update($attrs);

        return $type;
    }

    /**
     * Delete a member type.
     *
     * Guard: a registration type whose membership_type_id already has members
     * cannot be deleted (it would orphan their classification) — the operator
     * must deactivate it instead. Curated types cascade-delete their entries via
     * the member_type_entries FK.
     */
    public function delete(MemberType $type): void
    {
        if (
            $type->mode === MemberType::MODE_REGISTRATION
            && $type->membership_type_id !== null
            && Member::where('membership_type_id', $type->membership_type_id)->exists()
        ) {
            throw new \RuntimeException('Cannot delete a registration type that has members; deactivate it instead.');
        }

        $type->delete();
    }

    /**
     * Batch-renumber order_index to 10, 20, 30, … in the given id order.
     *
     * @param  array<int, int|string>  $orderedIds
     */
    public function reorder(array $orderedIds): void
    {
        $position = 10;
        foreach ($orderedIds as $id) {
            MemberType::whereKey($id)->update(['order_index' => $position]);
            $position += 10;
        }
    }

    /**
     * Derive a kebab slug from name_en, appending -2/-3/… on collision so the
     * unique index never trips.
     */
    private function uniqueSlug(string $nameEn): string
    {
        $base = Str::slug($nameEn) ?: 'type';
        $slug = $base;
        $suffix = 2;

        while (MemberType::where('slug', $slug)->exists()) {
            $slug = $base.'-'.$suffix;
            $suffix++;
        }

        return $slug;
    }
}
