<?php

use App\Services\IdCards\TemplateService;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * D4 backfill: every tenant must ship with exactly ONE default
 * `vertical-standard` ID-card template, otherwise on-join generation
 * (IssueService::autoIssueForMembership) no-ops because it finds no template.
 *
 * This is a DATA migration (a single INSERT via TemplateService), not a schema
 * change — it adds no columns, so it does NOT require regenerating
 * database/schema/tenant-schema.sql.
 *
 * Idempotent: skips any tenant that already has at least one template, so a
 * tenant's real/customised designs are never disturbed.
 *
 * Runs only inside real tenant context (tenants:migrate wraps each tenant in
 * tenancy()->initialized). The guard also keeps the migration a no-op during
 * the test suite's central `migrate:fresh` on the tenant connection (tenancy
 * is not initialized there), so the seeding logic is exercised directly
 * against TemplateService in tests instead of polluting the shared fixture.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! tenancy()->initialized) {
            return;
        }

        if (! Schema::hasTable('id_card_templates')) {
            return;
        }

        app(TemplateService::class)->seedDefaultForTenant();
    }

    public function down(): void
    {
        if (! tenancy()->initialized || ! Schema::hasTable('id_card_templates')) {
            return;
        }

        // Reversible, but destructive-safe: only remove the row IT created —
        // the sole, untouched seeded default. Guards: exactly one template
        // exists, it is a vertical-standard default, and it has NO issues. Any
        // of these failing means a tenant added/customised/used templates, so
        // we leave everything alone rather than nuke real data.
        if (DB::table('id_card_templates')->count() !== 1) {
            return;
        }

        $template = DB::table('id_card_templates')
            ->where('preset_key', 'vertical-standard')
            ->where('is_default', true)
            ->first();

        if ($template === null) {
            return;
        }

        $hasIssues = DB::table('id_card_issues')
            ->where('template_id', $template->id)
            ->exists();

        if ($hasIssues) {
            return;
        }

        DB::table('id_card_templates')->where('id', $template->id)->delete();
    }
};
