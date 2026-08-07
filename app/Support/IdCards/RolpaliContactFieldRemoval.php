<?php

namespace App\Support\IdCards;

use App\Models\IdCardTemplate;
use App\Models\Tenant;

/**
 * One-time data fix: Rolpali Sewa Samaj asked for the phone number to stop
 * printing on their member ID card (the "सम्पर्क नं" / Contact No row on the
 * `institutional-portrait-v2` preset).
 *
 * That preset is ALSO the live default for at least one OTHER tenant — NCDA —
 * with the exact same `contact_no` slot-map entry (confirmed 2026-07-15 via a
 * read-only production DB check: tenantncda.id_card_templates id=4, is_default
 * =1, carries the identical {"token":"contact_no","source":"column:phone",…}
 * entry as Rolpali). So this fix must NOT touch:
 *   - the shared SVG layout (resources/idcards/layouts/institutional-portrait-v2/front.svg), or
 *   - the shared code-level default (TenantIdCard::defaultFieldSlotMap()),
 * since either change would silently drop NCDA's phone field too.
 *
 * Instead this strips the `contact_no` entry out of Rolpali's OWN
 * `id_card_templates.options_json['fields']` rows only, gated on tenant
 * identity exactly like App\Support\Home\GuestCtaDefault::isRolpali() — a
 * pure id/slug check, no feature flag, so it can never fire for another
 * tenant. IssueService::applyFieldSlotMap() only ever writes a payload key for
 * an entry present in the map, so once the entry is gone the `{{contact_no}}`
 * token is never populated and Renderer::stripUnresolvedTokens() blanks it —
 * the value stops rendering.
 *
 * RESOLVED (2026-07-15, fix/idcard-hide-blank-field-rows): the static
 * "सम्पर्क नं :" label baked into front.svg used to keep rendering with nothing
 * after the colon, because it was markup, not a token. The row is now wrapped
 * `<g data-field="contact_no">…</g>` and Renderer::stripBlankFieldGroups()
 * removes the ENTIRE group — label included — whenever every token it wraps
 * (contact_no here) resolves blank, exactly what removeForTenant() produces
 * for Rolpali. The mechanism is generic (keyed off the `data-field` attribute,
 * not this specific token) and NCDA needs no changes: its contact_no entry
 * stays populated, so its row renders completely untouched. See
 * tests/Feature/IdCards/IdCardHideBlankFieldGroupTest.php for the end-to-end
 * proof of both outcomes.
 */
class RolpaliContactFieldRemoval
{
    /**
     * Only this preset carries the per-tenant field-slot map (see
     * App\Livewire\Superadmin\Tenants\TenantIdCard::presetSupportsSlotMap()).
     */
    public const PRESET_KEY = 'institutional-portrait-v2';

    /** Slot-map token this fix removes/restores. */
    public const TOKEN = 'contact_no';

    /**
     * The exact shape TenantIdCard::defaultFieldSlotMap() ships for this
     * token, used only to reverse the removal (down()/restoreForTenant()).
     */
    public const DEFAULT_ENTRY = [
        'token' => self::TOKEN,
        'source' => 'column:phone',
        'label_ne' => 'सम्पर्क नं',
    ];

    /**
     * The single tenant this fix targets. Matched against BOTH the tenant
     * primary key (id) and its unique slug, mirroring
     * App\Support\Home\GuestCtaDefault::isRolpali() — the tenant id is used
     * here ONLY as a one-time fix target, never baked into runtime feature
     * logic.
     */
    public const ROLPALI_TENANT = 'rolpali-sewa';

    /**
     * True ONLY for the Rolpali tenant. Pure identity check — no DB access, no
     * side effects — so this fix can never touch another tenant's data.
     */
    public static function isRolpali(?Tenant $tenant): bool
    {
        if ($tenant === null) {
            return false;
        }

        return $tenant->getTenantKey() === self::ROLPALI_TENANT
            || $tenant->slug === self::ROLPALI_TENANT;
    }

    /**
     * Strip the `contact_no` slot-map entry from every institutional-portrait-v2
     * id_card_templates row in the CURRENT tenant DB, but ONLY when that tenant
     * is Rolpali. Returns the number of templates changed (0 for every other
     * tenant, or when Rolpali has no matching rows / rows already lack the
     * entry).
     *
     * Idempotent: a template whose `fields` array has no `contact_no` entry is
     * left untouched (and not counted), and every OTHER entry (position,
     * addresses, citizenship, join date, estd, reg numbers) is preserved
     * as-is — this only ever filters ONE entry out of the array.
     */
    public static function removeForTenant(?Tenant $tenant): int
    {
        if (! self::isRolpali($tenant)) {
            return 0;
        }

        $changed = 0;

        IdCardTemplate::query()
            ->where('preset_key', self::PRESET_KEY)
            ->get()
            ->each(function (IdCardTemplate $template) use (&$changed): void {
                $options = is_array($template->options_json) ? $template->options_json : [];
                $fields = $options['fields'] ?? null;

                if (! is_array($fields) || $fields === []) {
                    return;
                }

                $filtered = array_values(array_filter(
                    $fields,
                    fn (mixed $field): bool => ! (is_array($field) && ($field['token'] ?? null) === self::TOKEN)
                ));

                if (count($filtered) === count($fields)) {
                    return; // no contact_no entry present — nothing to do
                }

                $options['fields'] = $filtered;
                $template->options_json = $options;
                $template->save();
                $changed++;
            });

        return $changed;
    }

    /**
     * Reverse of removeForTenant(): re-adds the standard `contact_no` slot-map
     * entry (DEFAULT_ENTRY) to every institutional-portrait-v2 template in the
     * CURRENT tenant DB that is missing it — but ONLY for Rolpali. Returns the
     * number of templates changed. Used by the migration's down().
     */
    public static function restoreForTenant(?Tenant $tenant): int
    {
        if (! self::isRolpali($tenant)) {
            return 0;
        }

        $changed = 0;

        IdCardTemplate::query()
            ->where('preset_key', self::PRESET_KEY)
            ->get()
            ->each(function (IdCardTemplate $template) use (&$changed): void {
                $options = is_array($template->options_json) ? $template->options_json : [];
                $fields = is_array($options['fields'] ?? null) ? $options['fields'] : [];

                $hasToken = collect($fields)->contains(
                    fn (mixed $field): bool => is_array($field) && ($field['token'] ?? null) === self::TOKEN
                );

                if ($hasToken) {
                    return;
                }

                $fields[] = self::DEFAULT_ENTRY;
                $options['fields'] = $fields;
                $template->options_json = $options;
                $template->save();
                $changed++;
            });

        return $changed;
    }
}
