<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class AdminMailAccount extends Model
{
    protected $fillable = [
        'admin_user_id',
        'display_name',
        'email_address',
        'smtp_host',
        'smtp_port',
        'smtp_encryption',
        'smtp_username',
        'smtp_password',
        'imap_host',
        'imap_port',
        'imap_encryption',
        'imap_username',
        'imap_password',
        'is_verified',
        'last_synced_at',
    ];

    protected function casts(): array
    {
        return [
            'smtp_password' => 'encrypted',
            'imap_password' => 'encrypted',
            'smtp_port' => 'integer',
            'imap_port' => 'integer',
            'is_verified' => 'boolean',
            'last_synced_at' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<AdminUser, $this>
     */
    public function adminUser(): BelongsTo
    {
        return $this->belongsTo(AdminUser::class);
    }

    /**
     * @return HasMany<MailMessage, $this>
     */
    public function messages(): HasMany
    {
        return $this->hasMany(MailMessage::class, 'admin_user_id', 'admin_user_id');
    }

    /**
     * @return HasMany<MailContact, $this>
     */
    public function contacts(): HasMany
    {
        return $this->hasMany(MailContact::class, 'admin_user_id', 'admin_user_id');
    }
}
