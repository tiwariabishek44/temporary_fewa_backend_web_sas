<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Models\TenantLegalDocument;
use Illuminate\Contracts\View\View;
use Mews\Purifier\Facades\Purifier;

/**
 * Renders a tenant's superadmin-authored legal documents on guaranteed-public,
 * dedicated URLs (/legal/privacy-policy, /legal/terms-and-conditions) intended
 * for the Google Play Store console.
 *
 * These are distinct from the tenant-admin website CMS pages
 * (/privacy-policy, /terms-and-conditions) and the legal_documents module's
 * /legal/{document:slug} compliance pages — this controller is never gated and
 * always returns HTTP 200 (with a "not published yet" placeholder when empty)
 * so the store link never 404s.
 */
class TenantLegalController extends Controller
{
    public function privacy(): View
    {
        return $this->render(
            TenantLegalDocument::TYPE_PRIVACY,
            __('nav.public.privacy'),
        );
    }

    public function terms(): View
    {
        return $this->render(
            TenantLegalDocument::TYPE_TERMS,
            __('nav.public.terms'),
        );
    }

    private function render(string $type, string $title): View
    {
        $tenantId = (string) tenant('id');

        $body = $tenantId !== ''
            ? TenantLegalDocument::bodyFor($tenantId, $type)
            : null;

        // Body is pre-sanitized on save; re-clean on render as defense in depth
        // (the column could be touched out-of-band, and double-cleaning is cheap
        // and idempotent for already-safe HTML).
        $body = ($body !== null && trim($body) !== '')
            ? Purifier::clean($body, 'richtext')
            : null;

        return view('public.legal-document', [
            'title' => $title,
            'body' => $body,
        ]);
    }
}
