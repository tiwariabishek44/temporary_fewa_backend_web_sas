<?php

namespace App\Models;

use App\Support\I18n\HasTranslatableJson;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * A nested sub-organization inside a parent tenant's own DB (tenant-scoped
 * table, plain Eloquent model — NOT a stancl VirtualColumn model). Later
 * tasks add the current-suborg scope, resolution middleware, an observer,
 * and the admin UI on top of this table.
 */
class SubOrg extends Model
{
    use HasTranslatableJson;
    use SoftDeletes;

    protected $table = 'sub_orgs';

    public const STATUS_ACTIVE = 'active';

    public const STATUS_SUSPENDED = 'suspended';

    protected $fillable = [
        'slug', 'name_en', 'name_ne', 'status', 'sdui_layout_key', 'settings', 'created_by',
    ];

    /**
     * Layer B (dynamic i18n): `name` is stored as a canonical JSON column and
     * exposed as `name_en`/`name_ne`/`name_ko` STORED generated columns.
     */
    protected array $translatable = ['name'];

    /** `name_en` is NOT NULL at the DB level. */
    protected array $translatableNotNull = ['name'];

    protected $casts = [
        'settings' => 'array',
    ];

    public function isActive(): bool
    {
        return $this->status === self::STATUS_ACTIVE;
    }

    public function isSuspended(): bool
    {
        return $this->status === self::STATUS_SUSPENDED;
    }
}
