<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\URL;

class MemberDocument extends Model
{
    use HasFactory;

    protected $fillable = [
        'membership_id',
        'document_type_id',
        'file_id',
        'status',
        'remarks_en',
        'remarks_ne',
        'uploaded_by',
        'reviewed_by',
        'reviewed_at',
    ];

    protected $casts = [
        'reviewed_at' => 'datetime',
    ];

    public function membership(): BelongsTo
    {
        return $this->belongsTo(Membership::class);
    }

    public function documentType(): BelongsTo
    {
        return $this->belongsTo(DocumentType::class);
    }

    public function file(): BelongsTo
    {
        return $this->belongsTo(File::class);
    }

    public function uploader(): BelongsTo
    {
        return $this->belongsTo(User::class, 'uploaded_by');
    }

    public function reviewer(): BelongsTo
    {
        return $this->belongsTo(AdminUser::class, 'reviewed_by');
    }

    public function fileUrl(): ?string
    {
        $file = $this->file;
        $ownerUserId = $this->membership?->member?->user_id;

        if (! $file || ! $ownerUserId) {
            return null;
        }

        return URL::temporarySignedRoute(
            'files.private',
            now()->addMinutes(15),
            [
                'path' => $file->path,
                'uid' => $ownerUserId,
            ]
        );
    }

    public function previewUrl(): ?string
    {
        $file = $this->file;
        $ownerUserId = $this->membership?->member?->user_id;

        if (! $file || ! $ownerUserId) {
            return null;
        }

        return URL::temporarySignedRoute(
            'files.private',
            now()->addMinutes(15),
            [
                'path' => $file->path,
                'uid' => $ownerUserId,
                'preview' => 1,
            ]
        );
    }
}
