<?php

use App\Support\Content\FoundingClientDemoContent;
use Illuminate\Database\Migrations\Migration;

/**
 * Strip the founding client's (LAK — a liquor association) seeded demo content
 * out of every EXISTING tenant's CMS.
 *
 * `StaticPagesSeeder` planted the founding client's own copy on every tenant it
 * provisioned: liquor associate names (Kathmandu Distillers / Valley Spirits /
 * Everest Imports), a "Responsible Distribution" motto, distribution/retailer
 * wording — and A REAL NAMED INDIVIDUAL as the president of every tenant's home
 * page. That last one is personal data of someone with no relationship to any
 * other tenant, which makes this a PRIVACY remediation, not a branding polish.
 *
 * The seeder has since been de-branded, but its `exists()` guards mean it never
 * revisits a tenant it already seeded — so already-provisioned tenants keep the
 * old rows forever. This migration is the remediation for those tenants, and it
 * targets the exact values the old seeder wrote so a migrated tenant and a
 * freshly-provisioned one end up with byte-identical content.
 *
 * SURGICAL: every rewrite is keyed on the verbatim old-seeder string, so a
 * tenant that edited the field via the CMS never matches and is left untouched.
 * That also makes this idempotent — the second pass matches nothing.
 *
 * DATA migration only (no schema change), so it does NOT alter the shape in
 * database/schema/tenant-schema.sql. The dump's cutoff header still needs to
 * advance to this filename for `tenants:dump-schema --check` (CI) to pass; a
 * fresh tenant that loads the dump therefore skips this migration entirely,
 * which is correct — it is seeded from the already de-branded seeder and has
 * nothing to clean.
 *
 * Runs only inside real tenant context: `tenants:migrate` wraps each tenant in
 * `tenancy()->initialized`. The guard also makes this a no-op during the test
 * suite's central tenant-connection `migrate:fresh` (tenancy is not initialized
 * there), so it never pollutes the shared test fixture — the logic is exercised
 * directly against FoundingClientDemoContent in tests instead.
 *
 * @see FoundingClientDemoContent
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! tenancy()->initialized) {
            return;
        }

        FoundingClientDemoContent::debrandCurrentTenant();
    }

    public function down(): void
    {
        // Intentionally irreversible.
        //
        // The only thing a down() could do is write the founding client's
        // branding — and a real person's name — back onto every tenant. That is
        // precisely the privacy leak this migration exists to close, so we will
        // not re-introduce it on a rollback. The neutral placeholders left
        // behind are valid, self-consistent content, so nothing downstream
        // depends on the old values coming back.
    }
};
