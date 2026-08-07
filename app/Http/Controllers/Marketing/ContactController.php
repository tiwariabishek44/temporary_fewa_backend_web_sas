<?php

namespace App\Http\Controllers\Marketing;

use App\Http\Controllers\Controller;
use App\Http\Requests\Marketing\StoreLeadRequest;
use App\Models\LandingPage;
use App\Models\MarketingLead;
use App\Models\PlatformSetting;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\RateLimiter;

class ContactController extends Controller
{
    public function show(): View
    {
        return view('marketing.contact', [
            'page' => LandingPage::findPublishedBySlug('contact'),
        ]);
    }

    public function store(StoreLeadRequest $request): RedirectResponse
    {
        $rateKey = 'lead-store:' . $request->ip();
        $perHour = (int) PlatformSetting::get(
            'marketing.lead_rate_limit_per_ip_per_hour',
            5,
        );

        if (RateLimiter::tooManyAttempts($rateKey, $perHour)) {
            return back()
                ->withInput()
                ->withErrors(['message' => __('Too many submissions from your network. Try again later.')]);
        }

        RateLimiter::hit($rateKey, 60 * 60);

        MarketingLead::create([
            'type' => $request->input('type', MarketingLead::TYPE_CONTACT),
            'name' => $request->string('name')->toString(),
            'email' => strtolower($request->string('email')->toString()),
            'phone' => $request->string('phone')->toString() ?: null,
            'organization' => $request->string('organization')->toString() ?: null,
            'message' => $request->string('message')->toString(),
            'locale' => app()->getLocale(),
            'source_page' => substr((string) $request->input('source_page', '/contact'), 0, 250),
            'status' => MarketingLead::STATUS_NEW,
            'ip_address' => $request->ip(),
            'user_agent' => substr((string) $request->userAgent(), 0, 500),
        ]);

        return redirect()
            ->route('marketing.contact.show')
            ->with('lead_received', true);
    }
}
