@extends('layouts.public')

@section('title', $campaign->localizedTitle($locale))

@section('content')
    {{-- Hero --}}
    <section class="relative bg-brand-primary px-3 py-12 sm:px-6 lg:px-8">
        <div class="mx-auto max-w-7xl">
            <a href="{{ route('public.fundraiser') }}" class="text-sm text-white/70 hover:text-white">&larr; {{ __('All Campaigns') }}</a>
            <h1 class="mt-3 text-3xl font-bold text-white sm:text-4xl">{{ $campaign->localizedTitle($locale) }}</h1>
            @if ($campaign->localizedSummary($locale))
                <p class="mt-3 max-w-3xl text-lg text-white/80">{{ $campaign->localizedSummary($locale) }}</p>
            @endif
        </div>
    </section>

    <section class="bg-surface px-3 py-8 sm:px-6 lg:px-8">
        <div class="mx-auto max-w-7xl">
            <div class="grid gap-8 lg:grid-cols-3">
                {{-- Main Content --}}
                <div class="space-y-6 lg:col-span-2">
                    {{-- Progress --}}
                    @if ($campaign->show_progress_bar && $campaign->goal_amount_npr)
                        <div class="border border-border bg-white p-6 shadow-sm">
                            <div class="flex items-end justify-between">
                                <div>
                                    <div class="text-3xl font-bold text-brand-primary">{{ __('NPR') }} {{ number_format($totalRaised, 0) }}</div>
                                    <div class="text-sm text-text-muted">{{ __('raised of') }} {{ __('NPR') }} {{ number_format((float)$campaign->goal_amount_npr, 0) }} {{ __('goal') }}</div>
                                </div>
                                <div class="text-right">
                                    <div class="text-2xl font-bold text-text">{{ $donorCount }}</div>
                                    <div class="text-sm text-text-muted">{{ __('donors') }}</div>
                                </div>
                            </div>
                            <div class="mt-4 h-3 w-full overflow-hidden bg-gray-200">
                                <div class="h-full bg-brand-primary transition-all" style="width: {{ min($progressPercent ?? 0, 100) }}%"></div>
                            </div>
                        </div>
                    @endif

                    {{-- Hero Image --}}
                    @if ($campaign->heroMedia)
                        <div class="overflow-hidden border border-border bg-white shadow-sm">
                            <img src="{{ Storage::disk($campaign->heroMedia->disk)->url($campaign->heroMedia->path) }}" alt="{{ $campaign->localizedTitle($locale) }}" class="w-full object-cover" loading="lazy">
                        </div>
                    @endif

                    {{-- Body --}}
                    @if ($campaign->localizedBody($locale))
                        <div class="border border-border bg-white p-6 shadow-sm prose prose-sm max-w-none">
                            {!! nl2br(e($campaign->localizedBody($locale))) !!}
                        </div>
                    @endif

                    {{-- Donation Form --}}
                    @if ($campaign->isAcceptingDonations())
                        <div id="donate" class="border border-border bg-white p-6 shadow-sm">
                            <h2 class="text-xl font-bold text-text">{{ __('Make a Donation') }}</h2>

                            @if (session('success'))
                                <div class="mt-4 border border-green-200 bg-green-50 px-4 py-3 text-sm text-green-700">{{ session('success') }}</div>
                            @endif

                            @if ($errors->any())
                                <div class="mt-4 border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-700">
                                    <ul class="list-disc list-inside">
                                        @foreach ($errors->all() as $error)
                                            <li>{{ $error }}</li>
                                        @endforeach
                                    </ul>
                                </div>
                            @endif

                            <form action="{{ route('public.fundraiser.donate', $campaign->slug) }}" method="POST" enctype="multipart/form-data" class="mt-6 space-y-6">
                                @csrf

                                {{-- Tier Selector --}}
                                @if ($campaign->tiers->isNotEmpty())
                                    <div>
                                        <label class="block text-sm font-semibold text-text mb-3">{{ __('Select Amount') }}</label>
                                        <div class="grid gap-3 sm:grid-cols-2 md:grid-cols-3">
                                            @foreach ($campaign->tiers as $tier)
                                                <label class="relative flex cursor-pointer items-center gap-3 border border-border p-4 transition hover:border-brand-primary has-[:checked]:border-brand-primary has-[:checked]:bg-brand-primary/5">
                                                    <input type="radio" name="tier_id" value="{{ $tier->id }}" data-amount="{{ $tier->amount_npr }}" class="peer sr-only" onchange="document.getElementById('amount_npr').value = this.dataset.amount">
                                                    <div>
                                                        <div class="font-bold text-text">{{ __('NPR') }} {{ number_format((float)$tier->amount_npr, 0) }}</div>
                                                        <div class="text-xs text-text-muted">{{ $tier->localizedLabel($locale) }}</div>
                                                    </div>
                                                </label>
                                            @endforeach
                                        </div>
                                    </div>
                                @endif

                                {{-- Custom Amount --}}
                                <div>
                                    <label for="amount_npr" class="block text-sm font-semibold text-text">{{ __('Donation Amount (NPR)') }} *</label>
                                    <input type="number" id="amount_npr" name="amount_npr" step="0.01" min="{{ $campaign->min_donation_npr }}" @if($campaign->max_donation_npr) max="{{ $campaign->max_donation_npr }}" @endif value="{{ old('amount_npr') }}" required
                                        class="mt-1 w-full border border-border px-3 py-2 text-sm focus:border-brand-primary focus:outline-none focus:ring-2 focus:ring-brand-primary/40">
                                    <p class="mt-1 text-xs text-text-muted">{{ __('Minimum:') }} {{ __('NPR') }} {{ number_format((float)$campaign->min_donation_npr, 0) }}</p>
                                </div>

                                {{-- Guest Fields --}}
                                @guest
                                    <div class="grid gap-4 sm:grid-cols-2">
                                        <div>
                                            <label class="block text-sm font-semibold text-text">{{ __('Your Name') }} *</label>
                                            <input type="text" name="donor_name" value="{{ old('donor_name') }}" required
                                                class="mt-1 w-full border border-border px-3 py-2 text-sm focus:border-brand-primary focus:outline-none focus:ring-2 focus:ring-brand-primary/40">
                                        </div>
                                        <div>
                                            <label class="block text-sm font-semibold text-text">{{ __('Email') }}</label>
                                            <input type="email" name="donor_email" value="{{ old('donor_email') }}"
                                                class="mt-1 w-full border border-border px-3 py-2 text-sm focus:border-brand-primary focus:outline-none focus:ring-2 focus:ring-brand-primary/40">
                                        </div>
                                        <div>
                                            <label class="block text-sm font-semibold text-text">{{ __('Phone') }}</label>
                                            <input type="text" name="donor_phone" value="{{ old('donor_phone') }}"
                                                class="mt-1 w-full border border-border px-3 py-2 text-sm focus:border-brand-primary focus:outline-none focus:ring-2 focus:ring-brand-primary/40">
                                        </div>
                                    </div>
                                @endguest

                                {{-- Message --}}
                                <div>
                                    <label class="block text-sm font-semibold text-text">{{ __('Message (optional)') }}</label>
                                    <textarea name="message" rows="2" class="mt-1 w-full border border-border px-3 py-2 text-sm focus:border-brand-primary focus:outline-none focus:ring-2 focus:ring-brand-primary/40">{{ old('message') }}</textarea>
                                </div>

                                {{-- Anonymous --}}
                                <label class="flex items-center gap-2 text-sm text-text">
                                    <input type="checkbox" name="is_anonymous" value="1" {{ old('is_anonymous') ? 'checked' : '' }} class="border-border text-brand-primary focus:ring-brand-primary/40">
                                    {{ __('Donate anonymously') }}
                                </label>

                                {{-- Payment Method --}}
                                @if ($campaign->paymentMethods->isNotEmpty())
                                    <div>
                                        <label class="block text-sm font-semibold text-text mb-3">{{ __('Payment Method') }}</label>
                                        @foreach ($campaign->paymentMethods as $pm)
                                            <div class="mb-4 border border-border p-4">
                                                <h4 class="font-semibold text-text">{{ $pm->name_en }}</h4>
                                                @if ($pm->instructions_en)
                                                    <p class="mt-1 text-sm text-text-muted">{{ $pm->instructions_en }}</p>
                                                @endif
                                                @foreach ($pm->paymentAccounts->where('is_active', true) as $account)
                                                    <div class="mt-3 border-t border-border pt-3">
                                                        <label class="flex items-start gap-3 cursor-pointer">
                                                            <input type="radio" name="payment_method_account_id" value="{{ $account->id }}" class="mt-1 border-border text-brand-primary focus:ring-brand-primary/40">
                                                            <div class="text-sm">
                                                                <div class="font-semibold">{{ $account->label ?? $account->bank_name_en }}</div>
                                                                @if ($account->account_number)
                                                                    <div class="text-text-muted">{{ __('A/C:') }} {{ $account->account_number }}</div>
                                                                @endif
                                                                @if ($account->account_name_en)
                                                                    <div class="text-text-muted">{{ __('Name:') }} {{ $account->account_name_en }}</div>
                                                                @endif
                                                                @if ($account->branch_en)
                                                                    <div class="text-text-muted">{{ __('Branch:') }} {{ $account->branch_en }}</div>
                                                                @endif
                                                                @if ($account->qrCodeFile)
                                                                    <div class="mt-2">
                                                                        <img src="{{ Storage::disk($account->qrCodeFile->disk)->url($account->qrCodeFile->path) }}" alt="QR Code" class="h-32 w-32 border border-border" loading="lazy">
                                                                    </div>
                                                                @endif
                                                                @if ($account->instructions_en)
                                                                    <p class="mt-1 text-xs text-text-muted">{{ $account->instructions_en }}</p>
                                                                @endif
                                                            </div>
                                                        </label>
                                                    </div>
                                                @endforeach
                                            </div>
                                        @endforeach
                                    </div>
                                @endif

                                {{-- Slip Upload --}}
                                <div>
                                    <label class="block text-sm font-semibold text-text">{{ __('Upload Payment Slip') }}</label>
                                    <p class="mt-1 text-xs text-text-muted">{{ __('Upload a screenshot or photo of your payment slip (JPG, PNG, or PDF, max 5MB)') }}</p>
                                    <input type="file" name="slip_file" accept=".jpg,.jpeg,.png,.pdf"
                                        class="mt-2 w-full border border-border px-3 py-2 text-sm file:mr-4 file:border-0 file:bg-brand-primary/10 file:px-4 file:py-2 file:text-sm file:font-semibold file:text-brand-primary hover:file:bg-brand-primary/20">
                                </div>

                                {{-- Submit --}}
                                <button type="submit"
                                    class="w-full bg-brand-primary px-6 py-3 text-base font-bold text-white transition hover:bg-brand-primary/90 focus:outline-none focus:ring-2 focus:ring-brand-primary/40 sm:w-auto">
                                    {{ __('Donate Now') }}
                                </button>
                            </form>
                        </div>
                    @elseif ($campaign->status === 'completed')
                        <div class="border border-purple-200 bg-purple-50 p-6 text-center">
                            <p class="text-lg font-semibold text-purple-700">{{ __('This campaign has been completed. Thank you to all donors!') }}</p>
                        </div>
                    @endif
                </div>

                {{-- Sidebar --}}
                <div class="space-y-6">
                    {{-- Campaign Info --}}
                    <div class="border border-border bg-white p-6 shadow-sm">
                        <h3 class="text-sm font-bold uppercase tracking-wide text-text-muted">{{ __('Campaign Info') }}</h3>
                        <dl class="mt-4 space-y-3 text-sm">
                            @if ($campaign->starts_at)
                                <div class="flex justify-between">
                                    <dt class="text-text-muted">{{ __('Starts') }}</dt>
                                    <dd class="font-semibold text-text">{{ $campaign->starts_at->format('M d, Y') }}</dd>
                                </div>
                            @endif
                            @if ($campaign->ends_at)
                                <div class="flex justify-between">
                                    <dt class="text-text-muted">{{ __('Ends') }}</dt>
                                    <dd class="font-semibold text-text">{{ $campaign->ends_at->format('M d, Y') }}</dd>
                                </div>
                            @endif
                            <div class="flex justify-between">
                                <dt class="text-text-muted">{{ __('Status') }}</dt>
                                <dd class="font-semibold text-text capitalize">{{ $campaign->status }}</dd>
                            </div>
                        </dl>
                    </div>

                    {{-- Recent Donors --}}
                    @if ($recentDonors->isNotEmpty())
                        <div class="border border-border bg-white p-6 shadow-sm">
                            <h3 class="text-sm font-bold uppercase tracking-wide text-text-muted">{{ __('Recent Donors') }}</h3>
                            <ul class="mt-4 space-y-3">
                                @foreach ($recentDonors as $donor)
                                    <li class="flex items-center justify-between text-sm">
                                        <span class="text-text">{{ $donor->donor_name ?? 'Donor' }}</span>
                                        <span class="font-semibold text-text">{{ __('NPR') }} {{ number_format((float)$donor->amount_npr, 0) }}</span>
                                    </li>
                                @endforeach
                            </ul>
                        </div>
                    @endif

                    {{-- Share / CTA --}}
                    @if ($campaign->isAcceptingDonations())
                        <a href="#donate" class="block w-full bg-brand-primary px-6 py-3 text-center text-base font-bold text-white transition hover:bg-brand-primary/90">
                            {{ __('Donate Now') }}
                        </a>
                    @endif
                </div>
            </div>
        </div>
    </section>
@endsection
