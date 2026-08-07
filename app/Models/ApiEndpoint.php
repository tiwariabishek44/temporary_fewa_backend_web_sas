<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class ApiEndpoint extends Model
{
    protected $connection = 'central';

    protected $table = 'api_endpoints';

    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'middleware' => 'array',
            'path_params' => 'array',
            'request_rules' => 'array',
            'auth_required' => 'boolean',
            'is_orphaned' => 'boolean',
            'deprecated_at' => 'datetime',
            'last_synced_at' => 'datetime',
        ];
    }

    public function runs(): HasMany
    {
        return $this->hasMany(ApiEndpointRun::class);
    }

    public function fixtures(): HasMany
    {
        return $this->hasMany(ApiEndpointFixture::class);
    }

    public function pinnedFixtureForStatus(int $status): ?ApiEndpointFixture
    {
        return $this->fixtures()
            ->where('response_status', $status)
            ->latest()
            ->first();
    }
}
