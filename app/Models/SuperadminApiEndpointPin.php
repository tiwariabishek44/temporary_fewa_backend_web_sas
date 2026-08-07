<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class SuperadminApiEndpointPin extends Model
{
    protected $connection = 'central';

    protected $table = 'superadmin_api_endpoint_pins';

    protected $guarded = [];

    public function endpoint(): BelongsTo
    {
        return $this->belongsTo(ApiEndpoint::class, 'api_endpoint_id');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(SuperadminUser::class, 'superadmin_user_id');
    }
}
