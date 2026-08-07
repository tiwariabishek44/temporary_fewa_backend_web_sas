<?php

namespace App\Models;

use App\Models\Concerns\HasAddresses;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class MembershipRequest extends Model
{
    use HasAddresses;
    use HasFactory;

    protected $fillable = [
        'user_id',
        'membership_type_id',
        'name',
        'phone',
        'email',
        'province_id',
        'district_id',
        'local_level_id',
        'pan_number_en',
        'pan_number_ne',
        'custom_field_values',
        'status',
        'payment_status',
        'status_changed_at',
        'awaiting_payment_at',
        'submitted_at',
        'reviewed_at',
        'reviewer_id',
        'review_notes',
        'needs_more_info_reason',
        'submitted_via',
        'created_by_admin_id',
        'auto_verified_at',
        'grace_expires_at',
        'payment_slip_file_id',
        'source_form_submission_id',
    ];

    protected $casts = [
        'submitted_at' => 'datetime',
        'reviewed_at' => 'datetime',
        'auto_verified_at' => 'datetime',
        'status_changed_at' => 'datetime',
        'awaiting_payment_at' => 'datetime',
        'grace_expires_at' => 'datetime',
        'custom_field_values' => 'array',
    ];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function membershipType(): BelongsTo
    {
        return $this->belongsTo(MembershipType::class);
    }

    public function reviewer(): BelongsTo
    {
        return $this->belongsTo(AdminUser::class, 'reviewer_id');
    }

    public function createdByAdmin(): BelongsTo
    {
        return $this->belongsTo(AdminUser::class, 'created_by_admin_id');
    }

    public function documents(): HasMany
    {
        return $this->hasMany(MembershipRequestDocument::class);
    }

    public function fieldValues(): HasMany
    {
        return $this->hasMany(MembershipRequestFieldValue::class);
    }

    public function invoices(): HasMany
    {
        return $this->hasMany(Invoice::class);
    }

    public function paymentSlipFile(): BelongsTo
    {
        return $this->belongsTo(File::class, 'payment_slip_file_id');
    }

    public function province(): BelongsTo
    {
        return $this->belongsTo(Province::class);
    }

    public function district(): BelongsTo
    {
        return $this->belongsTo(District::class);
    }

    public function localLevel(): BelongsTo
    {
        return $this->belongsTo(LocalLevel::class);
    }
}
