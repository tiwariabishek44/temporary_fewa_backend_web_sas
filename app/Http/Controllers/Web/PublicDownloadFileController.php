<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Models\Download;
use Illuminate\Http\RedirectResponse;

class PublicDownloadFileController extends Controller
{
    public function __invoke(Download $download): RedirectResponse
    {
        abort_unless($download->publish_status === 'published', 404);

        $download->increment('download_count');

        $file = $download->file;
        abort_unless($file !== null, 404);

        $url = \Storage::disk($file->disk)->url($file->path);

        return redirect()->away($url);
    }
}
