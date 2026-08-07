<?php

namespace App\Models;

use App\Support\I18n\HasTranslatableJson;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class ProfessionalCategory extends Model
{
    use HasFactory;
    use HasTranslatableJson;

    /** field-bases stored as canonical JSON, exposed as _en/_ne/_ko generated cols */
    protected array $translatable = ['name', 'description'];

    /** bases whose required-locale (en) generated column is NOT NULL at the DB */
    protected array $translatableNotNull = ['name'];

    protected $fillable = [
        'key', 'name_en', 'name_ne',
        'description_en', 'description_ne',
        'position', 'is_active',
    ];

    protected $casts = [
        'is_active' => 'boolean',
        'position' => 'integer',
    ];

    public function fieldDefinitions(): HasMany
    {
        return $this->hasMany(ProfessionalFieldDefinition::class)->orderBy('position');
    }

    public function professionals(): HasMany
    {
        return $this->hasMany(Professional::class);
    }

    public function scopeActive($q)
    {
        return $q->where('is_active', true)->orderBy('position');
    }
}
