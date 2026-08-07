<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * Admin-managed payment frequency catalog (e.g. Monthly, Quarterly, "Every 45 days").
 *
 * A frequency is just a (unit, count) pair plus a display label. The loan
 * snapshots the chosen unit/count at creation time so the schedule stays
 * reproducible even if this row is later edited or deleted.
 */
class LoanRepaymentFrequency extends Model
{
    use HasFactory;
    use SoftDeletes;

    public const UNIT_DAYS = 'days';

    public const UNIT_WEEKS = 'weeks';

    public const UNIT_MONTHS = 'months';

    public const UNITS = [
        self::UNIT_DAYS,
        self::UNIT_WEEKS,
        self::UNIT_MONTHS,
    ];

    protected $fillable = [
        'name',
        'interval_unit',
        'interval_count',
        'is_active',
        'sort_order',
    ];

    protected $casts = [
        'interval_count' => 'integer',
        'sort_order' => 'integer',
        'is_active' => 'boolean',
    ];

    public function loans()
    {
        return $this->hasMany(Loan::class);
    }

    /**
     * How many periods of this frequency fit in a year — used to convert an
     * annual rate to the periodic rate the EMI formula expects.
     */
    public function periodsPerYear(): float
    {
        return match ($this->interval_unit) {
            self::UNIT_DAYS => 365.0 / max(1, (int) $this->interval_count),
            self::UNIT_WEEKS => 52.0 / max(1, (int) $this->interval_count),
            self::UNIT_MONTHS => 12.0 / max(1, (int) $this->interval_count),
            default => 12.0,
        };
    }

    public function scopeActive($query)
    {
        return $query->where('is_active', true);
    }
}
