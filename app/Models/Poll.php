<?php

namespace App\Models;

use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class Poll extends Model
{
    use HasFactory;
    use SoftDeletes;

    public const STATUS_DRAFT = 'draft';

    public const STATUS_PUBLISHED = 'published';

    public const STATUS_CLOSED = 'closed';

    /**
     * @var list<string>
     */
    protected $fillable = [
        'title',
        'description',
        'status',
        'max_selections',
        'allow_revote',
        'audience_filters',
        'opens_at',
        'closes_at',
        'published_at',
        'closed_at',
        'created_by_admin_user_id',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'audience_filters' => 'array',
            'allow_revote' => 'boolean',
            'max_selections' => 'integer',
            'opens_at' => 'datetime',
            'closes_at' => 'datetime',
            'published_at' => 'datetime',
            'closed_at' => 'datetime',
        ];
    }

    public function options(): HasMany
    {
        return $this->hasMany(PollOption::class)->orderBy('sort_order')->orderBy('id');
    }

    public function votes(): HasMany
    {
        return $this->hasMany(PollVote::class);
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(AdminUser::class, 'created_by_admin_user_id');
    }

    public function scopePublished(Builder $query): Builder
    {
        return $query->where('status', self::STATUS_PUBLISHED);
    }

    /**
     * SQL mirror of isOpen(). These two MUST stay semantically identical — if
     * they ever disagree, the list endpoint hides a poll a member can still
     * vote on (or offers one they cannot), which is worse than having no filter
     * at all. Tests\Feature\Api\V1\Voting\PollOpenSemanticsTest asserts they
     * agree row-by-row across the boundary cases (opens_at == now,
     * closes_at == now, both NULL) — extend it, never fork the logic.
     *
     * Semantics (identical to isOpen()):
     *   status = 'published'
     *   AND (opens_at IS NULL  OR opens_at <= now)   -- inclusive lower bound
     *   AND (closes_at IS NULL OR closes_at >  now)  -- EXCLUSIVE upper bound
     *
     * i.e. the half-open interval [opens_at, closes_at): a poll closing exactly
     * now is CLOSED. The comparison instant is supplied by PHP rather than SQL
     * NOW(), so the query and isOpen() always read the same clock even if the
     * database server's clock drifts from the app server's.
     */
    public function scopeOpenNow(Builder $query, ?CarbonInterface $now = null): Builder
    {
        $now ??= now();

        return $query
            ->where('status', self::STATUS_PUBLISHED)
            ->where(fn (Builder $q) => $q->whereNull('opens_at')->orWhere('opens_at', '<=', $now))
            ->where(fn (Builder $q) => $q->whereNull('closes_at')->orWhere('closes_at', '>', $now));
    }

    public function isOpen(): bool
    {
        if ($this->status !== self::STATUS_PUBLISHED) {
            return false;
        }

        $now = now();

        if ($this->opens_at !== null && $now->lt($this->opens_at)) {
            return false;
        }

        if ($this->closes_at !== null && $now->gte($this->closes_at)) {
            return false;
        }

        return true;
    }

    public function hasMemberVoted(int $memberId): bool
    {
        return $this->votes()->where('member_id', $memberId)->exists();
    }

    /**
     * Anonymous aggregate: option_id => vote count.
     *
     * @return array<int,int>
     */
    public function tally(): array
    {
        return $this->votes()
            ->selectRaw('poll_option_id, COUNT(*) as c')
            ->groupBy('poll_option_id')
            ->pluck('c', 'poll_option_id')
            ->map(static fn ($v) => (int) $v)
            ->toArray();
    }

    public function totalVotes(): int
    {
        return $this->votes()->distinct('member_id')->count('member_id');
    }
}
