<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Models\FrDonation;
use Illuminate\Contracts\View\View;

class PublicFundraiserDonationStatusController extends Controller
{
    public function __invoke(FrDonation $frDonation): View
    {
        $frDonation->load(['campaign', 'payments' => fn ($q) => $q->latest()]);

        return view('public.fundraiser.status', [
            'donation' => $frDonation,
            'locale' => app()->getLocale(),
        ]);
    }
}
