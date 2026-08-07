<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class AdBannerDismissal extends Model
{
    protected $fillable = [
        'ad_banner_id',
        'device_id',
        'dismissed_at',
    ];

    protected $casts = [
        'dismissed_at' => 'datetime',
    ];

    public function adBanner(): BelongsTo
    {
        return $this->belongsTo(AdBanner::class);
    }
}
