<?php

namespace App\Http\Controllers\Marketing;

use App\Http\Controllers\Controller;
use App\Models\LandingFaq;
use App\Models\Plan;
use Illuminate\Contracts\View\View;

class PricingController extends Controller
{
    public function __invoke(): View
    {
        $plans = Plan::query()->public()->get();
        $faqs = LandingFaq::query()
            ->active()
            ->where(fn ($q) => $q->whereNull('category')->orWhere('category', 'pricing'))
            ->get();

        return view('marketing.pricing', [
            'plans' => $plans,
            'faqs' => $faqs,
        ]);
    }
}
