<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class CertificateIssue extends Model
{
    use HasFactory;

    public const STATUS_DRAFT = 'draft';

    public const STATUS_GENERATED = 'generated';

    protected $fillable = [
        'template_id',
        'member_id',
        'membership_id',
        'issued_by',
        'issued_at',
        'serial',
        'payload_json',
        'status',
        'file_id',
        'visible_to_member',
        'member_signature_file_id',
        'render_started_at',
        'render_completed_at',
        'render_error',
        'render_status',
        'cache_hash',
        'pdf_file_id',
        'failure_reason',
    ];

    protected $casts = [
        'issued_at' => 'datetime',
        'payload_json' => 'array',
        'visible_to_member' => 'boolean',
        'render_started_at' => 'datetime',
        'render_completed_at' => 'datetime',
    ];

    public function template(): BelongsTo
    {
        return $this->belongsTo(CertificateTemplate::class, 'template_id');
    }

    public function member(): BelongsTo
    {
        return $this->belongsTo(Member::class, 'member_id');
    }

    public function membership(): BelongsTo
    {
        return $this->belongsTo(Membership::class, 'membership_id');
    }

    public function file(): BelongsTo
    {
        return $this->belongsTo(File::class, 'file_id');
    }

    public function memberSignatureFile(): BelongsTo
    {
        return $this->belongsTo(File::class, 'member_signature_file_id');
    }

    public function issuer(): BelongsTo
    {
        return $this->belongsTo(AdminUser::class, 'issued_by');
    }
}
