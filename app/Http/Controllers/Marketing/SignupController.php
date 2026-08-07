<?php

namespace App\Http\Controllers\Marketing;

use App\Http\Controllers\Controller;
use App\Http\Requests\Marketing\StoreSignupRequest;
use App\Mail\SignupVerificationMail;
use App\Models\Plan;
use App\Models\PlatformSetting;
use App\Models\SignupRequest;
use App\Services\Signup\SubdomainReservation;
use Illuminate\Contracts\View\View;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;

class SignupController extends Controller
{
    public function __construct(
        protected SubdomainReservation $reservation,
    ) {}

    public function show(Request $request): View|RedirectResponse
    {
        if (! $this->publicSignupEnabled()) {
            return redirect()
                ->route('marketing.signup.disabled');
        }

        $planId = $request->integer('plan');
        $plan = $planId > 0
            ? Plan::query()->public()->find($planId)
            : null;

        return view('marketing.signup.form', [
            'plan' => $plan,
            'plans' => Plan::query()->public()->get(),
        ]);
    }

    public function store(StoreSignupRequest $request): RedirectResponse
    {
        if (! $this->publicSignupEnabled()) {
            return redirect()->route('marketing.signup.disabled');
        }

        if (! app()->environment('local')) {
            $rateKey = 'signup-store:' . $request->ip();
            $perDay = (int) PlatformSetting::get('signup.rate_limit_per_ip_per_day');

            if (RateLimiter::tooManyAttempts($rateKey, $perDay)) {
                return back()
                    ->withInput()
                    ->withErrors(['admin_email' => __('Too many signup attempts from your network. Try again later.')]);
            }

            RateLimiter::hit($rateKey, 60 * 60 * 24);
        }

        $ttlHours = (int) PlatformSetting::get('signup.verification_ttl_hours');
        $plan = $request->resolvedPlan();

        $signupRequest = SignupRequest::create([
            'organization_name' => $request->string('organization_name')->toString(),
            'admin_name' => $request->string('admin_name')->toString(),
            'admin_email' => strtolower($request->string('admin_email')->toString()),
            'admin_phone' => $request->string('admin_phone')->toString() ?: null,
            'chosen_subdomain' => $request->normalizedSubdomain(),
            'chosen_plan_id' => $plan?->id,
            'locale' => $request->resolvedLocale(),
            'verification_token' => Str::random(64),
            'status' => SignupRequest::STATUS_PENDING,
            'expires_at' => Carbon::now()->addHours($ttlHours),
            'ip_address' => $request->ip(),
            'user_agent' => substr((string) $request->userAgent(), 0, 500),
        ]);

        $verifyUrl = route('marketing.signup.verify', ['token' => $signupRequest->verification_token]);

        Mail::send(new SignupVerificationMail($signupRequest, $verifyUrl));

        return redirect()
            ->route('marketing.signup.sent')
            ->with('signup_request_id', $signupRequest->id);
    }

    public function sent(Request $request): View|RedirectResponse
    {
        $id = $request->session()->get('signup_request_id');

        if ($id === null) {
            return redirect()->route('marketing.signup.show');
        }

        $signupRequest = SignupRequest::find($id);
        if ($signupRequest === null) {
            return redirect()->route('marketing.signup.show');
        }

        return view('marketing.signup.sent', [
            'signupRequest' => $signupRequest,
        ]);
    }

    public function disabled(): View
    {
        return view('marketing.signup.disabled');
    }

    public function checkSubdomain(Request $request): JsonResponse
    {
        $candidate = strtolower(trim((string) $request->input('value', '')));

        $status = $this->reservation->status($candidate);

        return response()->json([
            'value' => $candidate,
            'status' => $status,
            'available' => $status === SubdomainReservation::AVAILABLE,
            'message' => match ($status) {
                SubdomainReservation::AVAILABLE => __('Available!'),
                SubdomainReservation::INVALID => __('Use 3–40 lowercase letters, digits, or hyphens.'),
                SubdomainReservation::RESERVED => __('That name is reserved.'),
                SubdomainReservation::TAKEN => __('Already in use.'),
                SubdomainReservation::HELD => __('Held by another signup right now.'),
            },
        ]);
    }

    protected function publicSignupEnabled(): bool
    {
        return (bool) PlatformSetting::get('signup.public_enabled');
    }
}
