<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class RecallItem extends Model
{
    use HasFactory;

    protected $fillable = [
        'recall_notice_id',
        'medicine_name', 'batch_number',
        'mfg_date', 'exp_date',
        'manufacturer_name', 'item_reason',
        'order_index',
    ];

    protected $casts = [
        'mfg_date' => 'date',
        'exp_date' => 'date',
    ];

    public function recallNotice(): BelongsTo
    {
        return $this->belongsTo(RecallNotice::class);
    }
}
