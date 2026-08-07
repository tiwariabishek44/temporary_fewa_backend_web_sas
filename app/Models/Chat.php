<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class Chat extends Model
{
    use HasFactory;

    public const TYPE_DM = 'dm';

    public const TYPE_GROUP = 'group';

    protected $fillable = [
        'type',
        'name',
        'description',
        'created_by_type',
        'created_by_user_id',
        'created_by_admin_id',
        'is_active',
        'is_all_members',
        'last_message_at',
    ];

    protected $casts = [
        'is_active' => 'boolean',
        'is_all_members' => 'boolean',
        'last_message_at' => 'datetime',
    ];

    public function creatorUser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by_user_id');
    }

    public function creatorAdmin(): BelongsTo
    {
        return $this->belongsTo(AdminUser::class, 'created_by_admin_id');
    }

    public function participants(): HasMany
    {
        return $this->hasMany(ChatParticipant::class);
    }

    public function activeParticipants(): HasMany
    {
        return $this->hasMany(ChatParticipant::class)->whereNull('left_at');
    }

    public function messages(): HasMany
    {
        return $this->hasMany(ChatMessage::class);
    }

    public function latestMessage(): HasOne
    {
        return $this->hasOne(ChatMessage::class)->latestOfMany();
    }
}
