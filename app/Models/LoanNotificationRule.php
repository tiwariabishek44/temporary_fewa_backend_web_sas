<?php

namespace App\Models;

use App\Support\I18n\HasTranslatableJson;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

/**
 * Admin-managed reminder rule — replaces the hard-coded stage list that used
 * to live in LoanReminderService.
 *
 * - offset_days < 0 -> send N days BEFORE the due date.
 * - offset_days == 0 -> send ON the due date.
 * - offset_days > 0 -> send N days AFTER the due date (overdue reminder).
 * - recurring_every_days, when set, repeats the rule every N days past the
 *   offset until the installment is paid (e.g. offset=7, recur=7 ->
 *   on day 7, 14, 21, … overdue).
 */
class LoanNotificationRule extends Model
{
    use HasFactory;
    use HasTranslatableJson;

    protected $fillable = [
        'stage_key',
        'label_en',
        'label_ne',
        'offset_days',
        'recurring_every_days',
        'is_active',
        'sort_order',
    ];

    /**
     * Layer B (dynamic i18n): `label` is stored as a canonical JSON column and
     * exposed as `label_en`/`label_ne`/`label_ko` STORED generated columns.
     */
    protected array $translatable = ['label'];

    /** `label_en` is NOT NULL at the DB level. */
    protected array $translatableNotNull = ['label'];

    protected $casts = [
        'offset_days' => 'integer',
        'recurring_every_days' => 'integer',
        'sort_order' => 'integer',
        'is_active' => 'boolean',
    ];

    public function scopeActive($query)
    {
        return $query->where('is_active', true);
    }

    public function isBeforeDue(): bool
    {
        return $this->offset_days < 0;
    }

    public function isOnDue(): bool
    {
        return $this->offset_days === 0;
    }

    public function isOverdue(): bool
    {
        return $this->offset_days > 0;
    }
}
