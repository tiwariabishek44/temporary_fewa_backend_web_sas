<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class AdBannerEvent extends Model
{
    public const TYPE_IMPRESSION = 'impression';

    public const TYPE_CLICK = 'click';

    public const TYPE_DISMISS = 'dismiss';

    public $timestamps = false;

    protected $fillable = [
        'ad_banner_id',
        'event_type',
        'page',
        'device_id',
        'user_id',
        'ip',
        'user_agent',
        'created_at',
    ];

    protected $casts = [
        'created_at' => 'datetime',
    ];

    public function adBanner(): BelongsTo
    {
        return $this->belongsTo(AdBanner::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
