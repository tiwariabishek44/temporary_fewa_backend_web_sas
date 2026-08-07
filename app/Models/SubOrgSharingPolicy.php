<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Schema;

class SubOrgSharingPolicy extends Model
{
    protected $table = 'sub_org_sharing_policies';

    protected $fillable = ['module_key', 'direction', 'mode'];

    public const DIRECTIONS = ['master_to_suborg', 'suborg_to_suborg', 'suborg_to_master'];

    public const MODES = ['allow', 'deny', 'on_approval'];

    /**
     * Resolve the effective sharing mode for a module + direction.
     *
     * Reads the tenant-DB override row if one exists; otherwise falls back
     * to the config('suborgs.sharing_defaults') map, and finally to 'deny'
     * (fail-closed) if the module/direction combination is unknown.
     *
     * Guarded by Schema::hasTable() because this can be called before the
     * suborgs migrations have run on a given connection (e.g. a Unit test
     * that never migrates the tenant schema) -- in that case skip straight
     * to the config default instead of throwing "table missing". Behavior
     * when the table exists is unchanged.
     */
    public static function mode(string $module, string $direction): string
    {
        $row = null;

        if (Schema::hasTable((new static)->getTable())) {
            $row = static::query()
                ->where('module_key', $module)
                ->where('direction', $direction)
                ->value('mode');
        }

        if ($row !== null) {
            return $row;
        }

        return (string) config("suborgs.sharing_defaults.{$module}.{$direction}", 'deny');
    }
}
