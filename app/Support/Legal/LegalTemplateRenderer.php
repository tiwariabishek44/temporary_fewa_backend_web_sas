<?php

declare(strict_types=1);

namespace App\Support\Legal;

use App\Models\Tenant;
use App\Models\TenantLegalDocument;
use Illuminate\Support\Facades\View;
use Mews\Purifier\Facades\Purifier;

/**
 * Renders the default, store-compliant Privacy Policy + Terms & Conditions
 * templates for a tenant and seeds them into the superadmin-owned
 * tenant_legal_documents table (central connection).
 *
 * The output is name-dynamic — the org name, contact email, website, and
 * "last updated" date are resolved from the live tenant row at render time —
 * and constrained to the Purifier `richtext` allow-list so it is safe to paste
 * straight into the Google Play / App Store consoles.
 *
 * Seeding is idempotent: a type is only (re)written when its stored body is
 * null/blank, unless $force is passed. This single guard lets provisioning
 * (ProvisionTenantJob) and the backfill command (tenants:seed-legal-docs) share
 * the exact same write path without ever clobbering authored content.
 */
final class LegalTemplateRenderer
{
    /** Blade view path per document type. */
    private const TEMPLATES = [
        TenantLegalDocument::TYPE_PRIVACY => 'legal.templates.privacy',
        TenantLegalDocument::TYPE_TERMS => 'legal.templates.terms',
    ];

    /**
     * Render one template type to sanitized, store-safe HTML for the given
     * tenant.
     *
     * @param  string  $type  One of TenantLegalDocument::TYPE_PRIVACY|TYPE_TERMS.
     */
    public static function render(string $type, Tenant $tenant): string
    {
        $view = self::TEMPLATES[$type] ?? null;
        if ($view === null) {
            throw new \InvalidArgumentException("Unknown legal document type: {$type}");
        }

        $orgName = trim((string) ($tenant->name ?? ''));
        $email = self::nullIfBlank($tenant->admin_email ?? null);

        $host = LegalDocumentLink::canonicalHost($tenant);
        $website = ($host !== null && $host !== '') ? 'https://'.$host : null;

        $html = View::make($view, [
            'orgName' => $orgName !== '' ? $orgName : 'this organization',
            'email' => $email,
            'website' => $website,
            'date' => now()->format('Y-m-d'),
        ])->render();

        return Purifier::clean($html, 'richtext');
    }

    /**
     * Seed both legal documents for a tenant into tenant_legal_documents.
     *
     * Writes a type only when its stored body is null/blank, unless $force.
     * Sets updated_by = null to mark a system seed. Returns the list of types
     * actually written (for logging / per-tenant reporting).
     *
     * @return array<int, string>
     */
    public static function seedFor(Tenant $tenant, bool $force = false): array
    {
        $written = [];

        foreach (TenantLegalDocument::TYPES as $type) {
            if (! $force) {
                $existing = TenantLegalDocument::bodyFor($tenant->getKey(), $type);
                if ($existing !== null && trim($existing) !== '') {
                    continue;
                }
            }

            TenantLegalDocument::updateOrCreate(
                ['tenant_id' => $tenant->getKey(), 'type' => $type],
                ['body' => self::render($type, $tenant), 'updated_by' => null],
            );

            $written[] = $type;
        }

        return $written;
    }

    private static function nullIfBlank(?string $value): ?string
    {
        $value = trim((string) $value);

        return $value !== '' ? $value : null;
    }
}
