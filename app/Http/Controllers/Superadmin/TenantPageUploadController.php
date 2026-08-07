<?php

namespace App\Http\Controllers\Superadmin;

use App\Http\Controllers\Controller;
use App\Models\Tenant;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Receives Trix image attachments for the superadmin Custom Pages editor and
 * stores them on the public disk under custom-pages/{tenant_id}/.
 *
 * The returned URL is HOST-RELATIVE (/storage/...) on purpose: the image is
 * embedded in a page that renders on the TENANT's domain while the editor runs
 * on the central superadmin domain — a relative URL resolves correctly on
 * both, since every host is served by the same app container and shared
 * storage volume.
 *
 * Images are public by design: they only ever appear inside pages that are
 * themselves public. Orphans (uploaded, then the page never saved) are
 * accepted as-is — the standard Trix trade-off.
 *
 * NOTE: Implicit route model binding does not apply here — the superadmin
 * routes carry a {centraldomain} domain parameter that collides with
 * positional argument injection (same pattern as ImpersonationController).
 * The tenant ID is read by name from the matched route and resolved manually
 * on the central connection.
 */
class TenantPageUploadController extends Controller
{
    public function __invoke(Request $request): JsonResponse
    {
        $tenantId = (string) $request->route('tenant');
        $tenant = Tenant::on('central')->findOrFail($tenantId);

        $request->validate([
            'file' => ['required', 'file', 'image', 'mimes:jpg,jpeg,png,webp', 'max:5120'],
        ]);

        $path = $request->file('file')->store('custom-pages/'.$tenant->getKey(), 'public');

        return response()->json(['url' => '/storage/'.$path]);
    }
}
