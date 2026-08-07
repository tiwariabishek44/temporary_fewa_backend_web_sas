<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class AdrReport extends Model
{
    use HasFactory;

    protected $fillable = [
        'tracking_id', 'member_id', 'medicine_id', 'status', 'submitted_at', 'reviewed_at',
        'patient_initials', 'patient_age', 'patient_gender', 'patient_weight_kg',
        'drug_name', 'drug_strength_dose', 'drug_route', 'therapy_from', 'therapy_to',
        'reaction_description', 'reaction_onset_date', 'seriousness', 'outcome',
        'other_medicines', 'medical_history', 'other_comments',
        'pharmacy_name_snapshot', 'dda_license_snapshot',
    ];

    protected $casts = [
        'submitted_at' => 'datetime',
        'reviewed_at' => 'datetime',
        'therapy_from' => 'date',
        'therapy_to' => 'date',
        'reaction_onset_date' => 'date',
        'patient_weight_kg' => 'decimal:2',
        'patient_age' => 'integer',
    ];

    public function getRouteKeyName(): string
    {
        return 'tracking_id';
    }

    public function member(): BelongsTo
    {
        return $this->belongsTo(Member::class);
    }

    public function medicine(): BelongsTo
    {
        return $this->belongsTo(Medicine::class);
    }

    public function attachments(): HasMany
    {
        return $this->hasMany(AdrReportAttachment::class);
    }

    public function feedback(): HasMany
    {
        return $this->hasMany(AdrReportFeedback::class)->orderBy('created_at');
    }

    public function scopeOwnedBy($query, int $memberId)
    {
        return $query->where('member_id', $memberId);
    }
}
