<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

class MarketingLead extends Model
{
    public const TYPE_CONTACT = 'contact';

    public const TYPE_NEWSLETTER = 'newsletter';

    public const TYPE_DEMO = 'demo_request';

    public const STATUS_NEW = 'new';

    public const STATUS_CONTACTED = 'contacted';

    public const STATUS_CONVERTED = 'converted';

    public const STATUS_DISMISSED = 'dismissed';

    public const STATUSES = [
        self::STATUS_NEW => 'New',
        self::STATUS_CONTACTED => 'Contacted',
        self::STATUS_CONVERTED => 'Converted',
        self::STATUS_DISMISSED => 'Dismissed',
    ];

    protected $connection = 'central';

    protected $table = 'marketing_leads';

    protected $fillable = [
        'type',
        'name',
        'email',
        'phone',
        'organization',
        'message',
        'locale',
        'source_page',
        'status',
        'notes',
        'ip_address',
        'user_agent',
    ];

    public function scopeOpen(Builder $query): Builder
    {
        return $query->whereIn('status', [self::STATUS_NEW, self::STATUS_CONTACTED]);
    }
}
