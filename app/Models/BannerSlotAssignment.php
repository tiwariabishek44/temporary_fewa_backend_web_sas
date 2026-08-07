<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class BannerSlotAssignment extends Model
{
    use HasFactory;

    protected $fillable = [
        'banner_id',
        'banner_slot_id',
        'weight',
        'order_index',
        'is_active',
    ];

    protected $casts = [
        'is_active' => 'bool',
    ];

    public function banner(): BelongsTo
    {
        return $this->belongsTo(Banner::class);
    }

    public function slot(): BelongsTo
    {
        return $this->belongsTo(BannerSlot::class, 'banner_slot_id');
    }
}
