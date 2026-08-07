<?php

namespace App\Models;

use App\Casts\JsonArrayPreserveFloat;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class AvailabilitySubmission extends Model
{
    use HasFactory;

    protected $guarded = ['id'];

    protected $casts = [
        'custom_fields' => JsonArrayPreserveFloat::class,
        'pending' => JsonArrayPreserveFloat::class,
        'is_available' => 'boolean',
        'is_published' => 'boolean',
        'submitted_at' => 'datetime',
        'approved_at' => 'datetime',
        'rejected_at' => 'datetime',
    ];

    public function network(): BelongsTo
    {
        return $this->belongsTo(AvailabilityNetwork::class, 'network_id');
    }

    /** For the admin moderation queue's district column (Task 8). */
    public function district(): BelongsTo
    {
        return $this->belongsTo(District::class, 'district_id');
    }
}
