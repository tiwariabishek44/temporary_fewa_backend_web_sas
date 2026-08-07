<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class AdminTodo extends Model
{
    protected $fillable = [
        'admin_user_id',
        'title',
        'order_index',
        'status',
    ];

    protected $casts = [
        'order_index' => 'integer',
    ];

    public function adminUser(): BelongsTo
    {
        return $this->belongsTo(AdminUser::class);
    }

    public function isDone(): bool
    {
        return $this->status === 'done';
    }
}
