<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class SduiLayout extends Model
{
    protected $connection = 'central';

    protected $fillable = ['key', 'name', 'description', 'status', 'version'];

    protected $casts = ['version' => 'integer'];

    public function navItems(): HasMany
    {
        return $this->hasMany(SduiLayoutNav::class, 'layout_id')->orderBy('position');
    }

    public function sections(): HasMany
    {
        return $this->hasMany(SduiLayoutSection::class, 'layout_id')->orderBy('position');
    }
}
