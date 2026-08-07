<?php

namespace App\Http\Controllers\Api\V1\Certificates;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\Certificates\StoreCertificateSignatureRequest;
use App\Models\CertificateIssue;
use App\Models\File;
use App\Support\Api\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

class CertificateController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $user = $request->user();
        $memberId = $user->member?->id;

        if (! $memberId) {
            return ApiResponse::paginated([
                'items' => [],
            ], null, [
                'page_size' => $request->integer('page_size', 10),
            ]);
        }

        $pageSize = max(5, min((int) $request->integer('page_size', 10), 50));
        $certificates = CertificateIssue::query()
            ->where('member_id', $memberId)
            ->where('visible_to_member', true)
            ->latest('issued_at')
            ->cursorPaginate($pageSize);

        $items = $certificates->map(fn (CertificateIssue $issue) => $this->transformCertificate($issue))->values();

        return ApiResponse::paginated([
            'items' => $items,
        ], $certificates, [
            'page_size' => $certificates->perPage(),
        ]);
    }

    public function storeSignature(StoreCertificateSignatureRequest $request, CertificateIssue $certificateIssue): JsonResponse
    {
        if (! $this->issueBelongsToUser($certificateIssue, $request->user()?->id)) {
            return ApiResponse::error('NOT_FOUND', __('Certificate not found.'), [], 404);
        }

        $file = File::query()->find($request->integer('signature_file_id'));
        if (! $file || $file->scope !== 'private') {
            return ApiResponse::error('VALIDATION_ERROR', __('Selected signature file is invalid.'), [
                'signature_file_id' => [__('Selected signature file is invalid.')],
            ], 422);
        }

        $certificateIssue->forceFill([
            'member_signature_file_id' => $file->id,
        ])->save();

        return ApiResponse::success([
            'certificate' => $this->transformCertificate($certificateIssue->fresh()),
        ]);
    }

    public function download(Request $request, CertificateIssue $certificateIssue): StreamedResponse
    {
        if (! $this->issueBelongsToUser($certificateIssue, $request->user()?->id)) {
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

    private function transformCertificate(CertificateIssue $issue): array
    {
        return [
            'id' => $issue->id,
            'serial' => $issue->serial,
            'issued_at' => optional($issue->issued_at)->toIso8601String(),
            'status' => $issue->status,
            'has_signature' => ! is_null($issue->member_signature_file_id),
            'member_signature_file_id' => $issue->member_signature_file_id,
            'file_id' => $issue->file_id,
            'download_url' => route('api.v1.certificates.download', $issue),
        ];
    }

    private function issueBelongsToUser(CertificateIssue $issue, ?int $userId): bool
    {
        if (! $userId) {
            return false;
        }

        return $issue->member?->user_id === $userId;
    }
}
