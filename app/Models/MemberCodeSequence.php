<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class MemberCodeSequence extends Model
{
    use HasFactory;

    public $timestamps = true;

    /**
     * @var list<string>
     */
    protected $fillable = [
        'type_code',
        'yy',
        'last_number',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'last_number' => 'integer',
        ];
    }
}
