<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class MembershipRequestFieldValue extends Model
{
    use HasFactory;

    protected $fillable = [
        'membership_request_id',
        'registration_field_id',
        'value',
    ];

    protected $casts = [
        'membership_request_id' => 'integer',
        'registration_field_id' => 'integer',
    ];

    public function membershipRequest(): BelongsTo
    {
        return $this->belongsTo(MembershipRequest::class);
    }

    public function registrationField(): BelongsTo
    {
        return $this->belongsTo(RegistrationField::class);
    }
}
