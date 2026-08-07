<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class AdrReportFeedback extends Model
{
    use HasFactory;

    protected $table = 'adr_report_feedback';

    protected $fillable = ['adr_report_id', 'admin_user_id', 'message', 'read_at'];

    protected $casts = ['read_at' => 'datetime'];

    public function report(): BelongsTo
    {
        return $this->belongsTo(AdrReport::class, 'adr_report_id');
    }

    public function adminUser(): BelongsTo
    {
        return $this->belongsTo(AdminUser::class);
    }
}
