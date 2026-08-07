<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ApiEndpointFixture extends Model
{
    protected $connection = 'central';

    protected $table = 'api_endpoint_fixtures';

    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'request_payload' => 'array',
            'response_headers' => 'array',
        ];
    }

    public function endpoint(): BelongsTo
    {
        return $this->belongsTo(ApiEndpoint::class, 'api_endpoint_id');
    }

    public function originatingRun(): BelongsTo
    {
        return $this->belongsTo(ApiEndpointRun::class, 'pinned_from_run_id');
    }
}
