<?php

namespace App\Services\Certificates;

use App\Models\AdminUser;
use App\Models\CertificateIssue;
use App\Models\CertificateTemplate;
use App\Models\File;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Throwable;

class IssueService
{
    /**
     * @param  array<string, mixed>  $payload
     */
    public function createDraft(
        CertificateTemplate $template,
        array $payload,
        AdminUser $actor,
        ?int $memberId = null,
        ?int $membershipId = null
    ): CertificateIssue {
        return CertificateIssue::query()->create([
            'template_id' => $template->id,
            'member_id' => $memberId,
            'membership_id' => $membershipId,
            'issued_by' => $actor->id,
            'serial' => $this->generateSerial($template),
            'payload_json' => $payload,
            'status' => CertificateIssue::STATUS_DRAFT,
            'render_started_at' => null,
            'render_completed_at' => null,
            'render_error' => null,
        ]);
    }

    /**
     * @return \Illuminate\Support\Collection<int, CertificateIssue>
     */
    public function listRecent(CertificateTemplate $template, int $limit = 10): Collection
    {
        return CertificateIssue::query()
            ->where('template_id', $template->id)
            ->latest('created_at')
            ->limit($limit)
            ->with(['member.user', 'issuer', 'file'])
            ->get();
    }

    public function finalize(CertificateIssue $issue, string $binary, string $disk = 'private'): CertificateIssue
    {
        $storage = Storage::disk($disk);

        $directory = 'certificates/issues/'.$issue->id;
        $storage->makeDirectory($directory);

        $filename = $issue->serial.'.png';
        $path = $directory.'/'.$filename;

        $storage->put($path, $binary);

        if ($issue->file_id) {
            $this->deleteFile($issue->file_id);
        }

        $file = File::query()->create([
            'disk' => $disk,
            'path' => $path,
            'original_name' => $filename,
            'mime_type' => 'image/png',
            'size' => strlen($binary),
            'scope' => 'private',
            'collection' => 'certificate_issue',
        ]);

        $issue->forceFill([
            'file_id' => $file->id,
            'status' => CertificateIssue::STATUS_GENERATED,
            'issued_at' => now(),
            'render_completed_at' => now(),
            'render_error' => null,
        ])->save();

        return $issue->fresh(['file', 'member.user']);
    }

    public function markRenderFailed(CertificateIssue $issue, Throwable $exception): void
    {
        if ($issue->file_id) {
            $this->deleteFile($issue->file_id);
            $issue->file_id = null;
        }

        $issue->forceFill([
            'status' => CertificateIssue::STATUS_DRAFT,
            'render_completed_at' => null,
            'render_error' => mb_substr($exception->getMessage(), 0, 65535),
        ])->save();
    }

    protected function generateSerial(CertificateTemplate $template): string
    {
        do {
            $serial = sprintf(
                'CERT-%s-%s',
                now()->format('Ymd'),
                Str::upper(Str::random(5))
            );
        } while (CertificateIssue::query()->where('serial', $serial)->exists());

        return $serial;
    }

    protected function deleteFile(int $fileId): void
    {
        $file = File::query()->find($fileId);

        if (! $file) {
            return;
        }

        $disk = Storage::disk($file->disk);
        $disk->delete($file->path);

        $file->delete();
    }
}
