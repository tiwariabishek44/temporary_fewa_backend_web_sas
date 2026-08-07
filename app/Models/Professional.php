<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Facades\Storage;

class Professional extends Model
{
    use HasFactory, SoftDeletes;

    public const STATUS_PENDING = 'pending';

    public const STATUS_APPROVED = 'approved';

    public const STATUS_REJECTED = 'rejected';

    protected $fillable = [
        'professional_category_id', 'user_id', 'status',
        'full_name', 'email', 'phone', 'license_number', 'photo_path',
        'photo_file_id', 'cover_file_id',
        'address', 'city', 'district',
        'province_id', 'district_id', 'local_level_id',
        'custom_fields',
        'rejection_reason', 'approved_at', 'approved_by',
    ];

    protected $casts = [
        'custom_fields' => 'array',
        'approved_at' => 'datetime',
    ];

    public function category(): BelongsTo
    {
        return $this->belongsTo(ProfessionalCategory::class, 'professional_category_id');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function approver(): BelongsTo
    {
        return $this->belongsTo(AdminUser::class, 'approved_by');
    }

    public function province(): BelongsTo
    {
        return $this->belongsTo(Province::class);
    }

    public function district(): BelongsTo
    {
        return $this->belongsTo(District::class, 'district_id');
    }

    public function localLevel(): BelongsTo
    {
        return $this->belongsTo(LocalLevel::class, 'local_level_id');
    }

    public function photoFile(): BelongsTo
    {
        return $this->belongsTo(File::class, 'photo_file_id');
    }

    public function coverFile(): BelongsTo
    {
        return $this->belongsTo(File::class, 'cover_file_id');
    }

    /**
     * Public URL for the 1:1 profile picture. Resolves the linked public File
     * first, then falls back to the legacy free-text `photo_path` (kept for
     * backward-compat with pre-FK records), then null.
     */
    public function photoUrl(): ?string
    {
        if ($this->photo_file_id && $this->photoFile) {
            return Storage::disk($this->photoFile->disk)->url($this->photoFile->path);
        }

        return $this->photo_path ? url('storage/'.$this->photo_path) : null;
    }

    /**
     * Public URL for the 16:9 cover picture, or null when unset. No legacy
     * fallback — cover is a new FK-only column.
     */
    public function coverUrl(): ?string
    {
        if ($this->cover_file_id && $this->coverFile) {
            return Storage::disk($this->coverFile->disk)->url($this->coverFile->path);
        }

        return null;
    }

    public function scopeApproved(Builder $q): Builder
    {
        return $q->where('status', self::STATUS_APPROVED);
    }

    public function scopePending(Builder $q): Builder
    {
        return $q->where('status', self::STATUS_PENDING);
    }

    public function scopeByCategory(Builder $q, int $id): Builder
    {
        return $q->where('professional_category_id', $id);
    }

    public function scopeSearch(Builder $q, string $term): Builder
    {
        $term = trim($term);
        if ($term === '') {
            return $q;
        }

        return $q->where(function (Builder $sub) use ($term) {
            $sub->where('full_name', 'like', "%{$term}%")
                ->orWhere('license_number', $term);
        });
    }
}
