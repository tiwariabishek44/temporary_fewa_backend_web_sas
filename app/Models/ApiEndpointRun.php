<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ApiEndpointRun extends Model
{
    public const UPDATED_AT = null;

    protected $connection = 'central';

    protected $table = 'api_endpoint_runs';

    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'request_headers' => 'array',
            'response_headers' => 'array',
            'dry_run' => 'boolean',
            'pinned' => 'boolean',
        ];
    }

    public function endpoint(): BelongsTo
    {
        return $this->belongsTo(ApiEndpoint::class, 'api_endpoint_id');
    }

    public function actor(): BelongsTo
    {
        return $this->belongsTo(SuperadminUser::class, 'ran_by_admin_user_id');
    }
}
