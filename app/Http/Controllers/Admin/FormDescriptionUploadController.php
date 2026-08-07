<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Support\Media\FileUploader;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Receives Trix image attachments dropped into the Form Generator's rich-text
 * description editors (EN + NE) and stores them on the PUBLIC disk under
 * form-descriptions/{form_id-or-bucket}/.
 *
 * Mirrors the superadmin Custom Pages upload (TenantPageUploadController): the
 * returned URL is HOST-RELATIVE (/storage/...) on purpose — the image is embedded
 * in a description that renders on the tenant's public domain, and a relative URL
 * resolves correctly regardless of which host serves the page (all hosts share
 * the same app container + storage volume). The image is public by design — it
 * only ever renders inside a public form page. Orphans (uploaded, then the form
 * never saved) are accepted as-is, the standard Trix trade-off.
 *
 * The route is gated by module:form_generator + admin.permission:form_generator.update
 * + auth:admin, so only authorised tenant admins reach this controller.
 *
 * Persisting a File row (via FileUploader) keeps the upload in the tenant's media
 * registry for consistency with the rest of the platform; the embedded <img src>
 * references the public path, which the `richtext` Purifier profile whitelists.
 */
class FormDescriptionUploadController extends Controller
{
    public function __invoke(Request $request, FileUploader $uploader): JsonResponse
    {
        $request->validate([
            'file' => ['required', 'file', 'image', 'mimes:jpg,jpeg,png,webp', 'max:5120'],
        ]);

        $file = $uploader->store($request->file('file'), 'form-descriptions', 'public');

        return response()->json([
            'url' => '/storage/'.$file->path,
        ]);
    }
}
