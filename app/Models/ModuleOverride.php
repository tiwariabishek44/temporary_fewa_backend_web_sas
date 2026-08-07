<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class ModuleOverride extends Model
{
    protected $connection = 'central';

    protected $primaryKey = 'module_key';

    public $incrementing = false;

    protected $keyType = 'string';

    protected $fillable = ['module_key', 'default_install'];

    protected $casts = [
        'default_install' => 'boolean',
    ];
}
