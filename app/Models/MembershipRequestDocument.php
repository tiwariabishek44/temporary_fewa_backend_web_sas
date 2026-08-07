<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\URL;

class MembershipRequestDocument extends Model
{
    use HasFactory;

    protected $fillable = [
        'membership_request_id',
        'document_type_id',
        'filepath',
        'original_name',
        'mime_type',
        'filesize',
        'status',
        'review_notes',
        'verified_at',
        'verified_by',
    ];

    protected $casts = [
        'verified_at' => 'datetime',
    ];

    public function membershipRequest(): BelongsTo
    {
        return $this->belongsTo(MembershipRequest::class);
    }

    public function documentType(): BelongsTo
    {
        return $this->belongsTo(DocumentType::class);
    }

    public function verifier(): BelongsTo
    {
        return $this->belongsTo(AdminUser::class, 'verified_by');
    }

    public function fileUrl(): ?string
    {
        if (! $this->filepath) {
            return null;
        }

        $ownerUserId = $this->membershipRequest?->user_id;

        if (! $ownerUserId) {
            return null;
        }

        return URL::temporarySignedRoute(
            'files.private',
            now()->addMinutes(15),
            [
                'path' => $this->filepath,
                'uid' => $ownerUserId,
            ]
        );
    }

    public function previewUrl(): ?string
    {
        if (! $this->filepath) {
            return null;
        }

        $ownerUserId = $this->membershipRequest?->user_id;

        if (! $ownerUserId) {
            return null;
        }

        return URL::temporarySignedRoute(
            'files.private',
            now()->addMinutes(15),
            [
                'path' => $this->filepath,
                'uid' => $ownerUserId,
                'preview' => 1,
            ]
        );
    }
}
