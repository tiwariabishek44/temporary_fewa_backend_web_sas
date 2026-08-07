<?php

namespace App\Http\Controllers\Api\V1\Site\Concerns;

use App\Support\Media\MediaResolver;

trait StaticPageHelpers
{
    protected function resolveLocale(): string
    {
        $locale = request('lang', app()->getLocale());

        return in_array($locale, ['en', 'ne'], true) ? $locale : app()->getLocale();
    }

    protected function translate(?string $en, ?string $ne, string $locale): string
    {
        if ($locale === 'ne' && filled($ne)) {
            return $ne;
        }

        return $en ?? '';
    }

    protected function mediaUrl(?string $path): string
    {
        return MediaResolver::url($path);
    }
}
