<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class AdrReportCounter extends Model
{
    protected $table = 'adr_report_counters';
    protected $primaryKey = 'year';
    public $incrementing = false;
    protected $keyType = 'int';

    protected $fillable = ['year', 'last_seq'];
}
