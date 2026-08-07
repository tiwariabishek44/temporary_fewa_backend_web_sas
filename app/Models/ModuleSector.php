<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class ModuleSector extends Model
{
    protected $connection = 'central';   // central DB

    protected $table = 'module_sector';

    protected $fillable = [
        'sector_id', 'module_key', 'override_default_install', 'sort_order',
    ];

    protected $casts = [
        'override_default_install' => 'boolean',
        'sort_order' => 'integer',
    ];

    public function sector()
    {
        return $this->belongsTo(Sector::class);
    }
}
