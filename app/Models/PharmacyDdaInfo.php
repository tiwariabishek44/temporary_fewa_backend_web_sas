<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PharmacyDdaInfo extends Model
{
    use HasFactory;

    protected $table = 'sector_pharma_dda_info';

    protected $fillable = [
        'member_id',
        'dda_license_no',
        'pharmacist_in_charge_name',
        'pharmacist_in_charge_phone',
        'next_renewal_date',
    ];

    protected $casts = [
        'next_renewal_date' => 'date',
    ];

    public function member(): BelongsTo
    {
        return $this->belongsTo(Member::class);
    }
}
