<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class SduiLayoutSection extends Model
{
    protected $connection = 'central';

    protected $fillable = ['layout_id', 'surface', 'position', 'widget_tag', 'config'];

    protected $casts = ['config' => 'array', 'position' => 'integer'];
}
