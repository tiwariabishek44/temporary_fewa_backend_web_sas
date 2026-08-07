<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class RecallReport extends Model
{
    use HasFactory;

    protected $fillable = [
        'recall_notice_id', 'recall_item_id', 'user_id', 'medicine_id',
        'pharmacy_name', 'address', 'contact_no', 'email', 'contact_person_name',
        'product_name', 'batch_number',
        'received_qty', 'sold_qty', 'stock_in_qty', 'returned_qty',
        'vendor', 'remarks',
        'submitted_at', 'ip_address',
    ];

    protected $casts = [
        'submitted_at' => 'datetime',
    ];

    public function recallNotice(): BelongsTo { return $this->belongsTo(RecallNotice::class); }
    public function recallItem(): BelongsTo   { return $this->belongsTo(RecallItem::class); }
    public function user(): BelongsTo         { return $this->belongsTo(User::class); }

    public function medicine(): BelongsTo
    {
        return $this->belongsTo(Medicine::class);
    }

    public function isStandalone(): bool
    {
        return $this->recall_notice_id === null && $this->recall_item_id === null;
    }
}
