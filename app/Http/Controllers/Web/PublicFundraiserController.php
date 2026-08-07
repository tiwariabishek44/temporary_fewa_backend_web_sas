<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Models\FrCampaign;
use Illuminate\Contracts\View\View;

class PublicFundraiserController extends Controller
{
    public function __invoke(): View
    {
        $locale = app()->getLocale();

        $campaigns = FrCampaign::published()
            ->featuredFirst()
            ->paginate(12);

        return view('public.fundraiser.index', [
            'campaigns' => $campaigns,
            'locale' => $locale,
        ]);
    }
}
