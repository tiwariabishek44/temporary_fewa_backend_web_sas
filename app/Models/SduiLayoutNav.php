<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class SduiLayoutNav extends Model
{
    protected $connection = 'central';

    protected $table = 'sdui_layout_nav';

    protected $fillable = ['layout_id', 'position', 'tab_id', 'label'];

    protected $casts = ['position' => 'integer'];
}
