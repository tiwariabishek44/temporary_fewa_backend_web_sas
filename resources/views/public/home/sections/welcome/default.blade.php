    {{-- Welcome card — full width on mobile, overlaps banner on desktop --}}
    @php($welcomeOrgName = \App\Support\Settings\Settings::get('org.name_'.app()->getLocale(), \App\Support\Settings\Settings::get('org.name_en', config('app.name'))))
    <div data-section="welcome" class="relative z-10 md:-mt-14 md:px-4 lg:px-8">
        <div class="md:mx-auto md:max-w-7xl">
            <div class="w-full bg-brand-primary-600 px-6 py-5 text-white shadow-xl md:max-w-[600px] sm:px-10 sm:py-7">
                <h1 class="font-display text-xl font-bold leading-snug sm:text-2xl md:text-3xl">
                    {{ __('Welcome to') }} {{ $welcomeOrgName }}
                </h1>
            </div>
        </div>
    </div>
