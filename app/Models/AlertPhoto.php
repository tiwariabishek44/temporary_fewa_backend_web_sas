<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property int $id
 * @property int $alert_id
 * @property string $path
 * @property int $sort_order
 */
class AlertPhoto extends Model
{
    use HasFactory;

    protected $fillable = [
        'alert_id',
        'path',
        'sort_order',
    ];

    protected $casts = [
        'sort_order' => 'int',
    ];

    public function alert(): BelongsTo
    {
        return $this->belongsTo(Alert::class);
    }
}
