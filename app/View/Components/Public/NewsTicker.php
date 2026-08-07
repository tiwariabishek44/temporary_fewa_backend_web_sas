<?php

namespace App\View\Components\Public;

use App\Services\PublicSite\TickerService;
use App\Support\Theme\Theme;
use Illuminate\View\Component;
use Illuminate\View\View;

class NewsTicker extends Component
{
    public function render(): View|\Illuminate\Contracts\View\View
    {
        $enabled = (bool) Theme::get('theme.marquee.enabled', false);
        $backgroundHex = Theme::get('theme.marquee.background_hex', '#C8102E');
        $textHex = Theme::get('theme.marquee.text_hex', '#FFFFFF');

        $items = collect();

        if ($enabled) {
            $items = app(TickerService::class)->items(10);
        }

        return view('components.public.news-ticker', [
            'enabled' => $enabled,
            'items' => $items,
            'backgroundHex' => $backgroundHex,
            'textHex' => $textHex,
        ]);
    }
}
