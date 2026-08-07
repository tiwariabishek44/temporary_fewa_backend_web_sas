<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Models\RemittanceEntry;
use App\Models\RemittancePage;
use Illuminate\Contracts\View\View;

/**
 * Public Remittance page — a card grid of the providers a tenant pays out for,
 * with an admin-managed page header (intro title/subtitle/address/note). Gated
 * by the `remittance` module (via the route group's `module:remittance`
 * middleware → 404 when off).
 *
 * PUBLIC visibility rule: every is_active entry is shown REGARDLESS of
 * is_example, so the seeded demo providers appear immediately after the module
 * is enabled and the page is never empty. Admins delete/replace them at will.
 */
class PublicRemittanceController extends Controller
{
    public function index(): View
    {
        $page = RemittancePage::query()->first() ?? new RemittancePage;

        $entries = RemittanceEntry::query()
            ->where('is_active', true)
            ->orderBy('sort_order')
            ->orderBy('id')
            ->get();

        return view('public.remittance.index', [
            'page' => $page,
            'pageCustom' => $page->custom_fields ?? [],
            'entries' => $entries,
        ]);
    }
}
