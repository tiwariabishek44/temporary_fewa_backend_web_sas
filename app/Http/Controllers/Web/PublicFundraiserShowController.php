<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Models\FrCampaign;
use Illuminate\Contracts\View\View;

class PublicFundraiserShowController extends Controller
{
    public function __invoke(FrCampaign $frCampaign): View
    {
        if (! in_array($frCampaign->status, [FrCampaign::STATUS_PUBLISHED, FrCampaign::STATUS_ACTIVE, FrCampaign::STATUS_COMPLETED], true)) {
            abort(404);
        }

        $frCampaign->load(['tiers' => fn ($q) => $q->where('is_active', true)->orderBy('sort_order'), 'paymentMethods' => fn ($q) => $q->where('is_active', true)->with('paymentAccounts')]);

        $locale = app()->getLocale();

        $recentDonors = $frCampaign->show_donor_names
            ? $frCampaign->donations()
                ->where('status', 'confirmed')
                ->where('is_anonymous', false)
                ->orderByDesc('created_at')
                ->limit(10)
                ->get(['donor_name', 'amount_npr', 'created_at', 'is_anonymous'])
            : collect();

        return view('public.fundraiser.show', [
            'campaign' => $frCampaign,
            'locale' => $locale,
            'totalRaised' => $frCampaign->totalConfirmedNpr(),
            'progressPercent' => $frCampaign->progressPercent(),
            'donorCount' => $frCampaign->donorCount(),
            'recentDonors' => $recentDonors,
        ]);
    }
}
