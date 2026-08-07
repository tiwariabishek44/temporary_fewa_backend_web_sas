<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class File extends Model
{
    use HasFactory;

    protected $fillable = [
        'disk',
        'path',
        'original_name',
        'mime_type',
        'size',
        'scope',
        'collection',
        'meta_json',
        'created_by',
        'owner_user_id',
    ];

    protected $casts = [
        'meta_json' => 'array',
    ];

    public function creator(): BelongsTo
    {
        return $this->belongsTo(AdminUser::class, 'created_by');
    }

    public function albums(): HasMany
    {
        return $this->hasMany(MediaAlbum::class, 'cover_file_id');
    }

    public function mediaItems(): HasMany
    {
        return $this->hasMany(MediaItem::class);
    }

    public function url(): string
    {
        return \Storage::disk($this->disk)->url($this->path);
    }
}
