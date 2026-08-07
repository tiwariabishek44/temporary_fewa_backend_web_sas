<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class UsageRecord extends Model
{
    use HasFactory;

    protected $connection = 'central';

    protected $table = 'usage_records';

    protected $fillable = [
        'tenant_id',
        'date',
        'sms_sent',
        'ai_calls',
        'storage_bytes',
        'api_calls',
        'active_members',
    ];

    protected function casts(): array
    {
        return [
            'date' => 'date',
            'sms_sent' => 'integer',
            'ai_calls' => 'integer',
            'storage_bytes' => 'integer',
            'api_calls' => 'integer',
            'active_members' => 'integer',
        ];
    }

    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class);
    }
}
