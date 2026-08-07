<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class MembershipImportBatch extends Model
{
    use HasFactory;

    protected $fillable = [
        'admin_user_id',
        'source_filename',
        'stored_disk',
        'stored_path',
        'total_rows',
        'success_count',
        'failure_count',
        'status',
        'error_report',
        'processed_at',
    ];

    protected function casts(): array
    {
        return [
            'error_report' => 'array',
            'processed_at' => 'datetime',
        ];
    }

    public function admin(): BelongsTo
    {
        return $this->belongsTo(AdminUser::class, 'admin_user_id');
    }

    public function rows(): HasMany
    {
        return $this->hasMany(MembershipImportRow::class, 'batch_id');
    }

    public function members(): HasMany
    {
        return $this->hasMany(Member::class, 'import_batch_id');
    }
}
