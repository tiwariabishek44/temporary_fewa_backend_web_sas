<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Foundation\Auth\User as Authenticatable;

class SuperadminUser extends Authenticatable
{
    use HasFactory;

    protected $connection = 'central';

    protected $table = 'superadmin_users';

    protected $fillable = [
        'name',
        'email',
        'password',
        'is_active',
        'preferred_api_tester_tenant_id',
    ];

    protected $hidden = [
        'password',
        'remember_token',
    ];

    protected function casts(): array
    {
        return [
            'password' => 'hashed',
            'is_active' => 'boolean',
            'last_login_at' => 'datetime',
        ];
    }
}
