<?php

namespace App\Models;

use App\Support\I18n\HasTranslatableJson;
use Database\Factories\FormFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Facades\Storage;

/**
 * A custom form whose fields are admin-defined and which collects anonymous
 * public submissions via a shareable /forms/{slug} link.
 *
 * Lives in the tenant database; rides the dynamically-set tenant connection
 * (no explicit $connection, like Loan / Professional).
 */
class Form extends Model
{
    /** @use HasFactory<FormFactory> */
    use HasFactory;

    use HasTranslatableJson;
    use SoftDeletes;

    /**
     * Layer B (dynamic i18n): translatable field-bases stored as canonical JSON
     * columns, with `_en`/`_ne`/`_ko` exposed as STORED generated columns.
     *
     * @var array<int, string>
     */
    protected array $translatable = ['title', 'description', 'success_message'];

    /**
     * `title_en` is NOT NULL at the DB level.
     *
     * @var array<int, string>
     */
    protected array $translatableNotNull = ['title'];

    /**
     * Explicit allow-list (replaces the former `$guarded = ['id']`): the
     * `HasTranslatableJson` trait merges the JSON bases into `$fillable`, which
     * flips a `$guarded` model into allow-list mode — so every mass-assignable
     * column must be enumerated here. Includes the `{base}` JSON columns and the
     * legacy `_en`/`_ne`/`_ko` suffix keys (routed into JSON by the trait).
     *
     * @var array<int, string>
     */
    protected $fillable = [
        'slug',
        'status',
        'opens_at',
        'closes_at',
        'max_submissions',
        'member_match_field_id',
        'banner_file_id',
        'notify_emails',
        'settings',
        'created_by',
        'title', 'title_en', 'title_ne', 'title_ko',
        'description', 'description_en', 'description_ne', 'description_ko',
        'success_message', 'success_message_en', 'success_message_ne', 'success_message_ko',
    ];

    protected $casts = [
        'opens_at' => 'datetime',
        'closes_at' => 'datetime',
        'max_submissions' => 'integer',
        'notify_emails' => 'array',
        'settings' => 'array',
    ];

    /** @return HasMany<FormField> */
    public function fields(): HasMany
    {
        return $this->hasMany(FormField::class)->orderBy('sort_order');
    }

    /** @return HasMany<FormSubmission> */
    public function submissions(): HasMany
    {
        return $this->hasMany(FormSubmission::class);
    }

    /** The phone field that drives member linking on submit (nullable). */
    public function memberMatchField(): BelongsTo
    {
        return $this->belongsTo(FormField::class, 'member_match_field_id');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(AdminUser::class, 'created_by');
    }

    /** Optional 3:2 cover/banner image, stored as a File on the public disk. */
    public function banner(): BelongsTo
    {
        return $this->belongsTo(File::class, 'banner_file_id');
    }

    /**
     * Public URL of the cover banner, or null when unset. Mirrors the ad-banner
     * accessor: resolves through the storing disk so it works on any filesystem.
     */
    public function bannerUrl(): ?string
    {
        $file = $this->banner;

        if ($file === null) {
            return null;
        }

        return Storage::disk($file->disk)->url($file->path);
    }

    public function getRouteKeyName(): string
    {
        return 'slug';
    }

    /**
     * Whether the form may accept a new submission right now:
     * published, inside any open/close window, and under any submission cap.
     */
    public function isAcceptingSubmissions(): bool
    {
        if ($this->status !== 'published') {
            return false;
        }

        $now = now();

        if ($this->opens_at && $now->lt($this->opens_at)) {
            return false;
        }

        if ($this->closes_at && $now->gte($this->closes_at)) {
            return false;
        }

        // NOTE: this count check is a non-atomic pre-flight gate (TOCTOU) — two
        // concurrent submitters can both read count < cap and both insert,
        // overshooting max_submissions. Phase 3's FormSubmissionService MUST
        // enforce the cap atomically at insert time (e.g. a transaction with a
        // lockForUpdate() count, or an insert guarded by the counted total) so
        // the cap holds under a race when max_submissions is near the limit.
        if ($this->max_submissions !== null && $this->submissions()->count() >= $this->max_submissions) {
            return false;
        }

        return true;
    }

    public function title(?string $locale = null): string
    {
        return $this->localized('title', $locale) ?? '';
    }
}
