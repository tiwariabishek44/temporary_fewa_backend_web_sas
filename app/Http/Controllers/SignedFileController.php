<?php

namespace App\Http\Controllers;

use App\Models\Tenant;
use App\Support\Tenancy\SignedFileToken;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use RuntimeException;
use Symfony\Component\HttpFoundation\Response;

class SignedFileController extends Controller
{
    public function show(Request $request): Response
    {
        // Read the token from the named route parameter to avoid the domain
        // parameter injection order issue: Route::domain('{centraldomain}')
        // causes Laravel to inject 'centraldomain' as the first typed param.
        $token = (string) $request->route('token', '');

        try {
            $payload = SignedFileToken::verify($token);
        } catch (RuntimeException $e) {
            abort(403, $e->getMessage());
        }

        $disk = $payload['disk'] ?? 'private';
        $path = $payload['path'] ?? '';

        // Reject any path that could escape the tenant prefix or smuggle bytes.
        if (
            $path === ''
            || str_contains($path, '..')
            || str_starts_with($path, '/')
            || str_contains($path, "\0")
            || preg_match('/[\r\n]/', $path) === 1
        ) {
            abort(403, 'Invalid signed-file path.');
        }

        if (! in_array($disk, ['private', 'public'], true)) {
            abort(403, 'Invalid signed-file disk.');
        }

        $tenant = Tenant::find($payload['tenant_id']);
        abort_if($tenant === null, 404);

        try {
            tenancy()->initialize($tenant);

            abort_unless(Storage::disk($disk)->exists($path), 404);

            /** @var \Illuminate\Filesystem\FilesystemAdapter $privateDisk */
            $privateDisk = Storage::disk($disk);

            return $privateDisk->response($path);
        } finally {
            tenancy()->end();
        }
    }
}
