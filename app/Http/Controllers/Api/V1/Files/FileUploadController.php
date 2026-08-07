<?php

namespace App\Http\Controllers\Api\V1\Files;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\Files\FileUploadRequest;
use App\Models\File;
use App\Rules\ApproximateAspectRatio;
use App\Support\Api\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;

class FileUploadController extends Controller
{
    /**
     * Image collections allowing webp + larger size, and their canonical scope /
     * aspect-ratio constraints. The professional directory is PUBLIC, so its two
     * collections are forced to the public disk regardless of the `scope` input.
     */
    private const IMAGE_COLLECTIONS = ['profile_banner', 'professional_photo', 'professional_cover'];

    /** Collections that must be stored publicly (override the `scope` input). */
    private const PUBLIC_ONLY_COLLECTIONS = ['professional_photo', 'professional_cover'];

    /** Aspect-ratio constraint per collection (expected ratio). */
    private const ASPECT_RATIOS = [
        'professional_photo' => 1.0,
        'professional_cover' => 16 / 9,
    ];

    public function store(FileUploadRequest $request): JsonResponse
    {
        $data = $request->validated();

        $file = $request->file('file');
        $collection = $data['collection'] ?? null;

        // Validate file content matches declared MIME type (magic number check)
        $detectedMime = mime_content_type($file->getRealPath());
        $allowedMimes = in_array($collection, self::IMAGE_COLLECTIONS, true)
            ? ['image/png', 'image/jpeg', 'image/webp']
            : ['application/pdf', 'image/png', 'image/jpeg'];
        if (! in_array($detectedMime, $allowedMimes, true)) {
            return ApiResponse::error('VALIDATION_ERROR', 'File content does not match an allowed type.', [], 422);
        }

        // Enforce aspect ratio for the professional directory images (1:1 photo,
        // 16:9 cover) — mirrors the web admin's ApproximateAspectRatio rule.
        if (isset(self::ASPECT_RATIOS[$collection])) {
            $aspectValidator = Validator::make(
                ['file' => $file],
                ['file' => [new ApproximateAspectRatio(self::ASPECT_RATIOS[$collection])]],
            );
            if ($aspectValidator->fails()) {
                return ApiResponse::error('VALIDATION', 'Invalid payload', $aspectValidator->errors()->toArray(), 422);
            }
        }

        // Professional directory images are public; everything else honors the
        // `scope` input (default private).
        $scope = in_array($collection, self::PUBLIC_ONLY_COLLECTIONS, true)
            ? 'public'
            : ($data['scope'] ?? 'private');
        $disk = $scope === 'public' ? 'public' : 'private';
        $directory = $collection ? 'uploads/'.$collection : 'uploads/misc';
        $mimeToExt = [
            'application/pdf' => 'pdf',
            'image/png' => 'png',
            'image/jpeg' => 'jpg',
            'image/webp' => 'webp',
        ];
        $filename = Str::uuid()->toString().'.'.($mimeToExt[$detectedMime] ?? $file->getClientOriginalExtension());

        Storage::disk($disk)->makeDirectory($directory);
        $path = $file->storeAs($directory, $filename, $disk);

        $model = File::query()->create([
            'disk' => $disk,
            'path' => $path,
            'original_name' => $file->getClientOriginalName(),
            'mime_type' => $file->getMimeType() ?: $file->getClientMimeType(),
            'size' => $file->getSize(),
            'scope' => $scope,
            'collection' => $collection,
            // Stamp the uploading end user so private-file authz (e.g.
            // registration-field `file` answers) can verify ownership directly
            // instead of walking value rows. Sanctum always authenticates a user
            // for this protected route.
            'owner_user_id' => $request->user()?->getAuthIdentifier(),
        ]);

        return ApiResponse::success([
            'file' => [
                'id' => $model->id,
                'scope' => $model->scope,
                'collection' => $model->collection,
                'path' => $model->path,
                'url' => $scope === 'public' ? Storage::disk($disk)->url($model->path) : null,
            ],
        ], [], 201);
    }
}
