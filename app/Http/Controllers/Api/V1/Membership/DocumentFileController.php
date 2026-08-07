<?php

namespace App\Http\Controllers\Api\V1\Membership;

use App\Http\Controllers\Controller;
use App\Models\MemberDocument;
use App\Support\Api\ApiResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\Response;

class DocumentFileController extends Controller
{
    public function __invoke(Request $request, MemberDocument $document): Response
    {
        $user = $request->user();

        if (! $user || $document->membership->member?->user_id !== $user->id) {
            return ApiResponse::error('NOT_FOUND', __('Document not found.'), [], 404);
        }

        $file = $document->file;

        if (! $file) {
            return ApiResponse::error('NOT_FOUND', __('File not available.'), [], 404);
        }

        return Storage::disk($file->disk)->download($file->path, $file->original_name);
    }
}
