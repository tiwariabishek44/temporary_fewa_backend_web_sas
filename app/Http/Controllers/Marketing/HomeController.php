<?php

namespace App\Http\Controllers\Marketing;

use App\Http\Controllers\Controller;
use App\Models\LandingTestimonial;
use App\Models\Plan;
use Illuminate\Contracts\View\View;

class HomeController extends Controller
{
    public function __invoke(): View
    {
        $featuredPlans = Plan::query()
            ->public()
            ->where('is_featured', true)
            ->limit(3)
            ->get();

        $testimonials = LandingTestimonial::query()
            ->active()
            ->limit(3)
            ->get();

        return view('marketing.home', [
            'featuredPlans' => $featuredPlans,
            'testimonials' => $testimonials,
        ]);
    }
}
