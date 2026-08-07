<?php
// app/Http/Controllers/Web/PublicProductShowController.php
namespace App\Http\Controllers\Web;

use App\Models\ProductListing;
use App\Services\ProductListings\ProductListingSettings;
use App\Support\Phone\WhatsAppLink;
use Illuminate\Contracts\View\View;

class PublicProductShowController
{
    public function __invoke(ProductListing $product): View
    {
        if (! ProductListingSettings::isPublicEnabled() || ! $product->isActive()) {
            abort(404);
        }

        $product->load(['images', 'businessListing', 'category']);
        $phone = $product->businessListing?->phone_primary;

        return view('public.product-listings.show', [
            'product' => $product,
            'callHref' => $phone ? 'tel:'.$phone : null,
            'whatsAppHref' => WhatsAppLink::for($phone),
        ]);
    }
}
