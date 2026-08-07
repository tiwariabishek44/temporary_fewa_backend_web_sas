<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class IdCardIssue extends Model
{
    use HasFactory;

    public const STATUS_DRAFT = 'draft';

    public const STATUS_GENERATED = 'generated';

    protected $fillable = [
        'template_id',
        'recipient_type',
        'recipient_id',
        'membership_id',
        'issued_by',
        'issued_at',
        'valid_from',
        'valid_until',
        'serial',
        'payload_json',
        'status',
        'file_id',
        'back_file_id',
        'visible_to_member',
        'render_started_at',
        'render_completed_at',
        'render_error',
        'render_status',
        'cache_hash',
        'failure_reason',
        'superseded_at',
        'superseded_by',
        'revoked_at',
        'revoked_by',
    ];

    protected $casts = [
        'issued_at' => 'datetime',
        'valid_from' => 'date',
        'valid_until' => 'date',
        'payload_json' => 'array',
        'visible_to_member' => 'boolean',
        'render_started_at' => 'datetime',
        'render_completed_at' => 'datetime',
        'superseded_at' => 'datetime',
        'revoked_at' => 'datetime',
    ];

    public function template(): BelongsTo
    {
        return $this->belongsTo(IdCardTemplate::class, 'template_id');
    }

    public function membership(): BelongsTo
    {
        return $this->belongsTo(Membership::class, 'membership_id');
    }

    public function file(): BelongsTo
    {
        return $this->belongsTo(File::class, 'file_id');
    }

    public function backFile(): BelongsTo
    {
        return $this->belongsTo(File::class, 'back_file_id');
    }

    public function issuer(): BelongsTo
    {
        return $this->belongsTo(AdminUser::class, 'issued_by');
    }

    public function supersededBy(): BelongsTo
    {
        return $this->belongsTo(AdminUser::class, 'superseded_by');
    }

    public function revokedBy(): BelongsTo
    {
        return $this->belongsTo(AdminUser::class, 'revoked_by');
    }

    /**
     * A "current" card is neither superseded by a later regenerate nor revoked.
     * The mobile `me()` endpoint and any verification path serve only current
     * cards so a replaced/invalidated card is never shown as authoritative.
     */
    public function scopeCurrent(Builder $query): Builder
    {
        return $query->whereNull('superseded_at')->whereNull('revoked_at');
    }

    /**
     * DESTRUCTIVE-ACTION GUARD (pairs with IssueService::isSoleLiveCard()).
     *
     * Rows that have NEVER produced an artefact — no front/back file, never issued,
     * never reached `generated`. Since a regenerate now REFRESHES the recipient's
     * existing row instead of minting a throwaway one, "delete the failed rows" is
     * only safe for rows in this scope: anything outside it is somebody's printed
     * card (its files are still on disk and its serial is still on the QR).
     *
     * Intended use: IdCardGenerator::clearFailed() must delete
     * `->where('render_status', 'failed')->neverRendered()` — NOT every failed row,
     * because a failed RE-render sits on a row that still holds the member's
     * previous, valid card.
     */
    public function scopeNeverRendered(Builder $query): Builder
    {
        return $query->whereNull('file_id')
            ->whereNull('back_file_id')
            ->whereNull('issued_at')
            ->where('status', '!=', self::STATUS_GENERATED);
    }

    /**
     * Row-level twin of scopeNeverRendered(): has this issue ever produced a card
     * somebody could be holding? Any one of the four signals is enough.
     */
    public function hasRenderedArtifacts(): bool
    {
        return $this->file_id !== null
            || $this->back_file_id !== null
            || $this->issued_at !== null
            || $this->status === self::STATUS_GENERATED;
    }

    public function isSuperseded(): bool
    {
        return $this->superseded_at !== null;
    }

    public function isRevoked(): bool
    {
        return $this->revoked_at !== null;
    }

    public function recipient(): ?Model
    {
        return match ($this->recipient_type) {
            'member' => Member::with('user')->find($this->recipient_id),
            'board_member' => BoardMember::find($this->recipient_id),
            'founding_member' => FoundingMember::find($this->recipient_id),
            default => null,
        };
    }

    public function isExpired(): bool
    {
        if ($this->valid_until === null) {
            return false;
        }

        return $this->valid_until->isPast();
    }

    public function verificationUrl(): string
    {
        return url('/verify/id-card/'.$this->serial);
    }
}
