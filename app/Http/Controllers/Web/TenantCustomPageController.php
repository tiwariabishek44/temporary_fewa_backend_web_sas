<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Models\TenantCustomPage;
use Illuminate\Contracts\View\View;
use Mews\Purifier\Facades\Purifier;

/**
 * Renders a tenant's superadmin-authored custom pages at /pages/{slug}.
 *
 * Unlike TenantLegalController (which always returns 200 with a placeholder
 * for the Play Store console), custom pages 404 when missing, unpublished, or
 * belonging to another tenant — drafts must never be publicly reachable.
 */
class TenantCustomPageController extends Controller
{
    public function show(string $slug): View
    {
        $tenantId = (string) tenant('id');
        abort_if($tenantId === '', 404);

        $page = TenantCustomPage::findPublished($tenantId, $slug);
        abort_if($page === null, 404);

        // Body is pre-sanitized on save; re-clean on render as defense in depth
        // (the column could be touched out-of-band, and double-cleaning is
        // cheap and idempotent for already-safe HTML).
        $body = ($page->body !== null && trim($page->body) !== '')
            ? Purifier::clean($page->body, 'richtext')
            : null;

        return view('public.custom-page', [
            'title' => $page->title,
            'body' => $body,
        ]);
    }
}
