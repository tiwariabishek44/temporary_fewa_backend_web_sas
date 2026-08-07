<?php

namespace App\Http\Controllers\Web\User;

use App\Http\Controllers\Controller;
use App\Models\CertificateIssue;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

class CertificateDownloadController extends Controller
{
    public function __invoke(CertificateIssue $certificateIssue): Response|StreamedResponse
    {
        $user = Auth::guard('web')->user();

        if ($certificateIssue->member?->user_id !== $user?->id || ! $certificateIssue->visible_to_member) {
            abort(404);
        }

        $file = $certificateIssue->file;

        if (! $file) {
            abort(404);
        }

        $disk = Storage::disk($file->disk);

        if (! $disk->exists($file->path)) {
            abort(404);
        }

        $filename = sprintf('%s.png', $certificateIssue->serial);

        return $disk->download($file->path, $filename);
    }
}
