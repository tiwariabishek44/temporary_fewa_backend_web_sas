<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class AdrReportAttachment extends Model
{
    use HasFactory;

    protected $fillable = ['adr_report_id', 'disk', 'path', 'original_name', 'mime_type', 'size_bytes'];

    protected $casts = ['size_bytes' => 'integer'];

    public function report(): BelongsTo
    {
        return $this->belongsTo(AdrReport::class, 'adr_report_id');
    }
}
