<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

class Sector extends Model
{
    protected $connection = 'central';

    protected $fillable = [
        'key', 'name', 'icon', 'color', 'description', 'default_layout_key', 'sort_order', 'is_active',
    ];

    protected $casts = [
        'is_active' => 'boolean',
        'sort_order' => 'integer',
    ];

    public function tenants()
    {
        return $this->hasMany(Tenant::class);
    }

    public function moduleSectors()
    {
        return $this->hasMany(ModuleSector::class);
    }

    /** @var array<int, string>|null */
    private ?array $allowedModuleCache = null;

    /**
     * Per-instance memoized set of module keys this sector permits. Used by
     * the request-time module gate; reading the pivot once per request and
     * answering allowsModule() from memory is cheaper than repeated EXISTS
     * lookups when many module-gated routes fire in a single request.
     *
     * @return array<int, string>
     */
    public function allowedModuleKeys(): array
    {
        if ($this->allowedModuleCache === null) {
            $this->allowedModuleCache = $this->moduleSectors()
                ->pluck('module_key')
                ->all();
        }

        return $this->allowedModuleCache;
    }

    public function allowsModule(string $key): bool
    {
        return in_array($key, $this->allowedModuleKeys(), true);
    }
}
