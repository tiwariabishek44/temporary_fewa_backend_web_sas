<?php

namespace App\Models\Concerns;

use App\Models\SeoMeta;
use Illuminate\Database\Eloquent\Relations\MorphOne;

trait HasSeoMeta
{
    public function seoMeta(): MorphOne
    {
        return $this->morphOne(SeoMeta::class, 'metable');
    }

    /**
     * Get or create SEO meta for this model
     */
    public function seo(): SeoMeta
    {
        return $this->seoMeta ?? $this->seoMeta()->create([]);
    }
}
