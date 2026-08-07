<?php

namespace App\Models;

use App\Services\IdCards\IssueService;
use App\Services\Membership\MemberCodeService;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\Log;
use Throwable;

class Membership extends Model
{
    use HasFactory;

    protected $fillable = [
        'member_id',
        'membership_type_id',
        'renewed_from_membership_id',
        'term_start',
        'term_end',
        'is_lifetime',
        'grace_expires_at',
        'status',
        'approved_by',
        'approved_at',
        'term_generation_source',
    ];

    protected function casts(): array
    {
        return [
            'term_start' => 'date',
            'term_end' => 'date',
            'approved_at' => 'datetime',
            'grace_expires_at' => 'datetime',
            'is_lifetime' => 'boolean',
        ];
    }

    public function member(): BelongsTo
    {
        return $this->belongsTo(Member::class);
    }

    public function membershipType(): BelongsTo
    {
        return $this->belongsTo(MembershipType::class);
    }

    public function renewedFrom(): BelongsTo
    {
        return $this->belongsTo(Membership::class, 'renewed_from_membership_id');
    }

    public function renewals(): HasMany
    {
        return $this->hasMany(Membership::class, 'renewed_from_membership_id');
    }

    public function approver(): BelongsTo
    {
        return $this->belongsTo(AdminUser::class, 'approved_by');
    }

    public function invoices(): HasMany
    {
        return $this->hasMany(Invoice::class, 'membership_term_id');
    }

    public function memberDocuments(): HasMany
    {
        return $this->hasMany(MemberDocument::class);
    }

    protected static function booted(): void
    {
        static::created(function (Membership $membership): void {
            $membership->issueMemberCodeIfNeeded();
            $membership->syncMemberLifetimeFlag();

            if ($membership->status === 'active') {
                $membership->autoIssueIdCard();
            }
        });

        static::updated(function (Membership $membership): void {
            if ($membership->status === 'active') {
                $membership->issueMemberCodeIfNeeded();

                if ($membership->wasChanged('status') && $membership->getOriginal('status') !== 'active') {
                    $membership->autoIssueIdCard();
                }
            }

            $membership->syncMemberLifetimeFlag();
        });
    }

    public function issueMemberCodeIfNeeded(): ?string
    {
        if ($this->status !== 'active') {
            return null;
        }

        return app(MemberCodeService::class)->ensureCode($this);
    }

    public function autoIssueIdCard(): void
    {
        try {
            app(IssueService::class)->autoIssueForMembership($this);
        } catch (Throwable $e) {
            Log::warning('id_cards.auto_issue.failed', [
                'membership_id' => $this->id,
                'error' => $e->getMessage(),
            ]);
        }
    }

    public function syncMemberLifetimeFlag(): void
    {
        $member = $this->member()->with('membershipType')->first();

        if (! $member) {
            return;
        }

        $hasLifetimeTerm = $member->memberships()
            ->where('is_lifetime', true)
            ->whereIn('status', ['active', 'pending'])
            ->exists();

        $member->forceFill([
            'is_lifetime' => $hasLifetimeTerm || (bool) optional($member->membershipType)->is_lifetime,
        ])->saveQuietly();
    }
}
