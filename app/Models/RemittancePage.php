<?php

namespace App\Models;

use App\Casts\JsonArrayPreserveFloat;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

/**
 * Page-header singleton for the public Remittance page. Exactly one row per
 * tenant (id=1), holding the page-scope custom fields (intro title, subtitle,
 * address, note, …).
 */
class RemittancePage extends Model
{
    use HasFactory;

    protected $table = 'remittance_page';

    protected $fillable = ['custom_fields'];

    protected $casts = [
        'custom_fields' => JsonArrayPreserveFloat::class,
    ];

    /**
     * Fetch (or lazily create) the single page row.
     *
     * `id` is guarded, so mass-assigning it via firstOrCreate would be dropped
     * and auto-increment a new row each time. We therefore return the first
     * existing row if any, else create one with id forced to 1 explicitly.
     */
    public static function singleton(): self
    {
        $existing = static::query()->orderBy('id')->first();
        if ($existing !== null) {
            return $existing;
        }

        $page = new static;
        $page->id = 1;
        $page->custom_fields = null;
        $page->save();

        return $page;
    }
}
