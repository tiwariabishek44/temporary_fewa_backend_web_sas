# Design: Superadmin legal docs — auto-seed, name-dynamic, footer + CMS reconciliation

**Date:** 2026-06-25
**Branch:** `feature/superadmin-legal-autoseed`
**Status:** Awaiting user review

## Problem

Every tenant needs a real Privacy Policy + Terms & Conditions for Google Play / Apple App Store submission (immediate driver: the **LAK** app on `lak.org.np`). The superadmin-authored legal system already exists (`TenantLegalDocument` → store-ready URLs at `/legal/privacy-policy` and `/legal/terms-and-conditions`), but:

1. **No tenant has content authored.** LAK's `/legal/privacy-policy` returns HTTP 200 but renders the "This document has not been published yet." placeholder. Authoring per-tenant by hand does not scale.
2. **The public footer links to the wrong surface.** It hardcodes the tenant-admin CMS pages (`/privacy-policy`, `/terms-and-conditions`), not the superadmin store-ready `/legal/*` URLs.
3. **Two competing legal surfaces confuse ownership.** The tenant-admin CMS privacy/terms editor duplicates the superadmin one. Legal docs should be superadmin-owned and centrally consistent.

## Goals

- Auto-populate every tenant's superadmin Privacy Policy + Terms with a sensible, store-compliant English default at **provisioning time** (new tenants) and via a one-shot **backfill** (existing tenants, incl. LAK).
- Make the content **name-dynamic**: substitute the org name, contact email, and website per tenant.
- Point the **footer** at the superadmin `/legal/*` URLs.
- **Remove** the tenant-admin CMS privacy/terms editor and redirect its old public URLs to `/legal/*`.
- Never overwrite a body a superadmin has already authored/edited.

## Non-goals (explicit, per scoping decisions)

- **Mobile API untouched.** `/api/v1/site/privacy` + `/api/v1/site/terms` keep reading the existing CMS models (`PrivacyPolicyPage` / `TermsPage`). Consequence — recorded as a **Phase-2 follow-up**: the in-app privacy/terms screens render frozen CMS content (which becomes uneditable once the admin editor is removed) and will diverge from the web `/legal/*` content until a later effort repoints the API to `TenantLegalDocument` and updates each Flutter app to render HTML.
- **CMS tables kept.** `privacy_policy_pages`, `privacy_policy_sections`, `terms_pages`, `terms_sections` stay in the DB (zero data loss, reversible). A later cleanup migration can drop them once confirmed unused.
- **`legal_documents` module untouched** (`/legal/{slug}` compliance pages are a separate surface).
- **Bilingual content** — English only for the seed. Tenants/superadmin can add Nepali later in the Legal tab.

## Background — the three legal surfaces

| Surface | Storage | URLs | Editor | Disposition |
|---|---|---|---|---|
| **A. Superadmin legal** | central `tenant_legal_documents` (single HTML `body`, keyed `tenant_id`+`type`) | `/legal/privacy-policy`, `/legal/terms-and-conditions` (`TenantLegalController`, ungated, always 200) | Superadmin → Tenant → **Legal** tab (`TenantDetail`) | **Keep + seed** |
| **B. Tenant CMS privacy/terms** | `PrivacyPolicyPage`+`PrivacyPolicySection`, `TermsPage`+`TermsSection` (bilingual, banner + sections) | `/privacy-policy`, `/terms-and-conditions` (`PublicPrivacyController` / `PublicTermsController`); **also** `/api/v1/site/privacy` + `/site/terms` | Tenant admin → CMS "Terms" tab (`CmsPage`) + `PrivacyPageEditor` / `TermsPageEditor` | **Remove web editor + redirect web URLs; API & tables kept** |
| **C. legal_documents module** | `legal_documents` | `/legal/{slug}` | Tenant admin | **Untouched** |

## Design

### Part 1 — Auto-seed + backfill (Surface A)

**Template files (English, placeholder-driven):**
- `resources/views/legal/templates/privacy.blade.php`
- `resources/views/legal/templates/terms.blade.php`

Rendered with `$orgName`, `$email`, `$website`, `$date`. Output is plain HTML constrained to the Purifier `richtext` allow-list (`h2`, `h3`, `p`, `ul`, `ol`, `li`, `strong`, `em`, `a`). Full draft text in the appendix below.

**Renderer — `app/Support/Legal/LegalTemplateRenderer.php`:**

```php
final class LegalTemplateRenderer
{
    /** Render one template type to sanitized, store-safe HTML. */
    public static function render(string $type, Tenant $tenant): string;

    /**
     * Seed both legal docs for a tenant into tenant_legal_documents.
     * Writes a type only when its body is null/blank, unless $force.
     * Returns the list of types actually written (for logging/reporting).
     *
     * @return array<int,string>
     */
    public static function seedFor(Tenant $tenant, bool $force = false): array;
}
```

- `render()` resolves placeholders from the live tenant row, renders the Blade template to a string, runs `Purifier::clean(..., 'richtext')`, returns HTML.
- `seedFor()` loops `TenantLegalDocument::TYPES`, and for each type does `updateOrCreate` **only if** `TenantLegalDocument::bodyFor(tenantId, type)` is null/blank (or `$force`). Sets `updated_by = null` (system seed). Idempotent ⇒ safe to re-run; this single guard makes provisioning and backfill use identical logic.

**Placeholder data sources (resolved at seed time):**

| Placeholder | Source | Fallback behavior |
|---|---|---|
| `{{ $orgName }}` | `Tenant::$name` | literal "this organization" |
| `{{ $email }}` | `Tenant::$admin_email` | omit the contact-email line |
| `{{ $website }}` | `LegalDocumentLink::canonicalHost($tenant)` → `https://<host>` | omit the website clause (tenant may have no domain yet) |
| `{{ $date }}` | seed date, `Y-m-d` ("Last updated") | — |

> **Contact-email note (for review):** defaults to the tenant **admin's** email — the only reliable contact at provisioning. It is a real address for store reviewers but is the admin's personal email made public; tenants can change it in the Legal tab. (Alternative considered: a generic `info@<domain>` that may not have a live mailbox — rejected as less reliable.)

**Provisioning hook — new step in `app/Jobs/ProvisionTenantJob.php`:**
Add `seed_legal_documents` after `seed_app_data`, wrapped in `ProvisioningLog::log()` for retry-safety + audit:

```php
ProvisioningLog::log($this->tenantId, 'seed_legal_documents',
    fn () => ['seeded' => LegalTemplateRenderer::seedFor($tenant)]);
```

(Reads/writes the central `tenant_legal_documents` table — no `$tenant->run()` needed.)

**Backfill — `app/Console/Commands/SeedTenantLegalDocsCommand.php`:**
`php artisan tenants:seed-legal-docs [--force] [--tenant=ID]`
- Iterates all tenants (or one via `--tenant`), calls `LegalTemplateRenderer::seedFor($tenant, $force)`.
- Default fills empties only; `--force` re-seeds even authored bodies.
- Prints a per-tenant summary (which types were written / skipped). Idempotent.

### Part 2 — Footer → Surface A

In `resources/views/components/public/footer.blade.php` (lines ~139 & ~146):
- `route('public.privacy')` → `route('public.legal.privacy-policy')`
- `route('public.terms')` → `route('public.legal.terms-and-conditions')`

Labels (`nav.public.privacy` / `nav.public.terms`) and the account/data-deletion links nearby are unchanged. These `/legal/*` routes are ungated and always resolve, so no try/catch or module guard is needed.

### Part 3 — Remove tenant-admin CMS privacy/terms editor (Surface B web)

**Admin UI:**
- `app/Livewire/Admin/Cms/CmsPage.php`: remove `'terms'` from `$allowedTabs` and the terms-tab branch; drop the `cms.terms.manage` permission check from `mount()`.
- Remove the terms tab from the CmsPage Blade view.
- Delete (or stop routing) `app/Livewire/Admin/Cms/PrivacyPageEditor.php` and `TermsPageEditor.php` and their views. **Decision:** delete the components + views (dead once unrouted); keep models/tables.
- `routes/tenant-web.php`: remove the admin redirect routes `admin.cms.terms` (~1308) and `admin.cms.privacy` (~1312); constrain the `admin.cms.pages.index` `{tab}` `where(...)` to `home|about|contact` (drop `terms`).
- Remove the admin sidebar/nav entry for terms/privacy (grep `AdminNavBuilder` / nav config for `cms.terms` / `admin.cms.terms`).

**Public web routes** (`routes/tenant-web.php`, inside `module:cms_pages`):
- Replace `Route::get('/privacy-policy', PublicPrivacyController::class)` with a **301 redirect** to `route('public.legal.privacy-policy')` (keep the `public.privacy` route name so nothing referencing it breaks).
- Replace `Route::get('/terms-and-conditions', PublicTermsController::class)` with a **301 redirect** to `route('public.legal.terms-and-conditions')` (keep the `public.terms` name).
- Delete the now-unused public views `resources/views/public/privacy.blade.php` and `terms.blade.php`.
- Delete `PublicPrivacyController` and `PublicTermsController` (web), now unreferenced.

**Kept intentionally:** `StaticPageRepository::privacy()/terms()`, the API controllers `Api/V1/Site/PrivacyPolicyController` + `TermsPageController`, their routes, all four DB tables, and the four models — so the mobile API keeps working unchanged (non-goal boundary).

### Idempotency & safety

- Seed writes only when the target body is empty (guard in `seedFor`), so provisioning retries and repeated backfills never clobber authored content.
- Store URLs already never 404; this upgrades the placeholder to real content with no route changes to Surface A.
- Keeping route names `public.privacy` / `public.terms` (as redirects) avoids `RouteNotFoundException` anywhere that still references them.

## Testing

- **Unit — `LegalTemplateRenderer`:** placeholder substitution; Purifier survival (allowed tags retained, disallowed stripped); fallbacks when email/website absent; `seedFor` writes empties, skips authored, `--force` overwrites.
- **Feature — provisioning:** after `ProvisionTenantJob`, both `tenant_legal_documents` rows exist with substituted name; re-running does not overwrite an authored body.
- **Feature — backfill command:** seeds an empty tenant, skips an authored one, `--force` overwrites; `--tenant=ID` scopes to one.
- **Feature — footer:** rendered footer links point to `/legal/privacy-policy` + `/legal/terms-and-conditions`.
- **Feature — redirects:** `GET /privacy-policy` → 301 → `/legal/privacy-policy`; same for terms.
- **Feature — admin:** CmsPage no longer accepts the `terms` tab; removed routes 404 / are gone.
- **Regression:** mobile API `/api/v1/site/privacy` + `/site/terms` still return the existing `{banner, sections[]}` shape (proves the non-goal boundary held).

## Rollout

1. Implement on `feature/superadmin-legal-autoseed`; `composer test` green; adversarial review pass.
2. PR → merge to `main` (at the merge/deploy gate, with user approval).
3. Post-deploy: run `php artisan tenants:seed-legal-docs` on prod to backfill all tenants.
4. Verify `https://lak.org.np/legal/privacy-policy` + `/legal/terms-and-conditions` now render real, name-substituted content → paste into Play Console + App Store Connect.
5. Spot-check the footer on a tenant site points to `/legal/*`.

## Known follow-ups (out of scope here)

- **Phase 2 — mobile unification:** repoint `/api/v1/site/privacy|terms` to `TenantLegalDocument` (one HTML section) and update each Flutter app's privacy/terms page to render HTML (`flutter_widget_from_html`). Until then the in-app screens show frozen CMS content.
- **Cleanup migration** dropping the four CMS tables + four models once Phase 2 lands and nothing reads them.
- Optional: a "Reset to template" action in the superadmin Legal tab (calls `LegalTemplateRenderer::render` with `force`).

---

## Appendix — Draft policy text (English)

> Placeholders: `{{ $orgName }}`, `{{ $email }}`, `{{ $website }}`, `{{ $date }}`. Lines in *[brackets]* render only when the source value is present.

### Privacy Policy

**Last updated: {{ $date }}**

This Privacy Policy explains how **{{ $orgName }}** ("we", "us", or "our") collects, uses, and protects your information when you use our website and mobile application (the "Services"). By using the Services you agree to this Policy.

**1. Information we collect**
- **Account & profile information** — your name, email address, phone number, and any profile details you provide.
- **Membership information** — membership type, application and renewal records, member identification, and uploaded documents.
- **Business / directory information** — listings, contact details, and media you choose to publish in our directory.
- **Payment records** — invoices and payment status (we do not store full card details).
- **Device & technical data** — device identifiers, push-notification tokens, app version, and basic usage information needed to operate the Services.

**2. How we use your information**
We use your information to provide and administer membership services; process applications, renewals, and payments; display directory listings you publish; send notices, reminders, and push notifications; operate and improve the app; and meet legal and regulatory obligations.

**3. How we share your information**
We do **not** sell your personal information. We share it only with: service providers who help us operate the Services (for example, hosting, push-notification, and SMS providers) under confidentiality obligations; public directory information that you choose to make visible; and authorities where required by law or to protect rights and safety.

**4. Data retention**
We keep your information for as long as your account or membership is active and as required to meet our legal, accounting, and reporting obligations. You may request deletion as described below.

**5. Your rights and choices**
You can access and update most of your information from within the app. You may request that we correct or delete your data. We provide self-service account and data deletion — see *[our website]({{ $website }}/account-deletion)* / the in-app settings — and we action verified requests in line with applicable law.

**6. Security**
We use reasonable technical and organizational measures to protect your information. No method of transmission or storage is completely secure, but we work to protect your data against unauthorized access, alteration, and disclosure.

**7. Children's privacy**
The Services are not directed to children under 16, and we do not knowingly collect their personal information. If you believe a child has provided us data, contact us so we can remove it.

**8. Changes to this Policy**
We may update this Policy from time to time. Material changes will be reflected by an updated "Last updated" date and, where appropriate, in-app notice.

**9. Contact us**
If you have questions about this Policy or your data, contact **{{ $orgName }}** *[by email at {{ $email }}]* *[or via {{ $website }}]*.

### Terms & Conditions

**Last updated: {{ $date }}**

These Terms & Conditions ("Terms") govern your use of the website and mobile application (the "Services") provided by **{{ $orgName }}** ("we", "us", or "our"). By using the Services you agree to these Terms.

**1. Acceptance**
By creating an account or using the Services, you confirm that you accept these Terms and our Privacy Policy. If you do not agree, do not use the Services.

**2. Eligibility & membership**
Certain features require membership. Membership is subject to our approval, applicable fees, and any membership rules we publish. You agree to provide accurate information and to keep it up to date.

**3. Your account**
You are responsible for safeguarding your account credentials and for all activity under your account. Notify us promptly of any unauthorized use.

**4. Acceptable use**
You agree not to misuse the Services — including unlawful activity, infringing others' rights, uploading harmful or misleading content, attempting to disrupt or gain unauthorized access to the Services, or using them to harass others.

**5. User content & listings**
You retain ownership of content you submit (such as directory listings and documents) and grant us a licence to host and display it as needed to operate the Services. You are responsible for the accuracy and legality of content you publish, and we may remove content that violates these Terms.

**6. Fees & payments**
Membership dues and other fees, where applicable, are described at the point of purchase. Unless stated otherwise or required by law, payments are non-refundable.

**7. Intellectual property**
The Services, including their design, text, and logos (other than your content), belong to us or our licensors and may not be copied or reused without permission.

**8. Disclaimers**
The Services are provided "as is" without warranties of any kind. We do not guarantee that the Services will be uninterrupted, error-free, or fit for a particular purpose.

**9. Limitation of liability**
To the extent permitted by law, we are not liable for indirect, incidental, or consequential damages arising from your use of the Services.

**10. Termination**
We may suspend or terminate access if you breach these Terms or where required to protect the Services or other users. You may stop using the Services and request account deletion at any time.

**11. Governing law**
These Terms are governed by the laws of Nepal, and disputes are subject to the courts of Nepal.

**12. Changes to these Terms**
We may update these Terms from time to time. Continued use after changes take effect constitutes acceptance of the revised Terms.

**13. Contact us**
For questions about these Terms, contact **{{ $orgName }}** *[by email at {{ $email }}]* *[or via {{ $website }}]*.
