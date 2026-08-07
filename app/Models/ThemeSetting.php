<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class ThemeSetting extends Model
{
    use HasFactory;

    protected $fillable = [
        'key',
        'value_string',
        'value_json',
        'value_bool',
        'value_int',
        'updated_by',
    ];

    protected $casts = [
        'value_json' => 'array',
        'value_bool' => 'boolean',
    ];
}
