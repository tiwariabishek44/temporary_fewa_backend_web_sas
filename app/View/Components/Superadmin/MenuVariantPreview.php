<?php

namespace App\View\Components\Superadmin;

use Illuminate\View\Component;
use Illuminate\View\View;

/**
 * Renders a fixed-aspect framed live preview of a public navbar variant
 * inside the Superadmin → Tenant → Menu tab picker.
 *
 * The component embeds the real `components.public.navigation-{slug}` partial
 * scaled to fit the card width. Tenant-context data (logo, org name, brand
 * colors) is pre-computed inside `$tenant->run(...)` by the caller and passed
 * in as `$data` — the same variable shape `App\View\Components\Public\Navigation`
 * passes to the variant blade in normal public-site rendering.
 */
class MenuVariantPreview extends Component
{
    /**
     * @param  string  $slug  Menu variant slug — must match a file at
     *                        `resources/views/components/public/navigation-{slug}.blade.php`.
     * @param  array<string, mixed>  $payload  Variant render data (locale,
     *                        supportedLocales, contactNumbers, supportEmail,
     *                        socialLinks, topbarColor, logoUrl, orgName, navLinks).
     *                        Named `payload` (not `data`) because `Illuminate\View\Component`
     *                        already reserves `$data` for its internal property bag —
     *                        a public property named `$data` collides with the
     *                        parent's `data()` method and never makes it to the view.
     */
    public function __construct(
        public string $slug,
        public array $payload = [],
    ) {
    }

    public function render(): View
    {
        return view('components.superadmin.menu-variant-preview');
    }
}
