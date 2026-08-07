{{--
    Facebook-style member hero header (shared). Mobile-first / app-like: a
    full-width cover banner, an overlapping circular avatar, then identity (name,
    member code, membership type) and a verified / under-review status indicator.

    Data comes from the App\View\Components\Public\MemberHero component (resolves
    the web-guard user). Design tokens only.

    TWO MODES:
      - default — display only. Every read-only surface.
      - $editable — the /you profile header. The cover and the avatar each carry
        their OWN <x-image-cropper>, wired to two SEPARATE Livewire properties on
        App\Livewire\User\Profile\MemberHero (bannerUpload / avatarUpload). Each
        one persists the instant it is cropped, via that component's
        updated<Property> hook — so you can change your cover without touching
        your photo, and vice versa. There is NO shared submit button, which is
        precisely the point: the two used to be fields at the BOTTOM of
        <livewire:user.profile.form> behind one "Save changes" that wrote both.

    The editable branch only works INSIDE that Livewire component — the cropper
    finds its component with $root.closest('[wire:id]'), and Alpine reaches the
    You shell only because Livewire injects it (layouts/you loads none itself).
--}}
<section class="overflow-hidden rounded-2xl border border-border bg-white shadow-sm" data-member-hero>
    {{-- COVER banner — full-width, graceful brand-tinted default when none. --}}
    <div class="relative h-32 w-full bg-brand-primary/10 sm:h-44 md:h-52">
        @if ($coverUrl)
            <img
                src="{{ $coverUrl }}"
                alt="{{ __('profile.hero.cover_alt') }}"
                class="h-full w-full object-cover"
                loading="lazy"
            >
        @else
            {{-- Default cover: subtle brand gradient so the hero never looks broken. --}}
            <div class="h-full w-full bg-gradient-to-br from-brand-primary/20 via-brand-primary/10 to-surface" aria-hidden="true"></div>
        @endif

        @if ($editable)
            {{-- COVER editor — top-right pill over the banner, Facebook-style.
                 Its own cropper bound to its own Livewire property, so it saves
                 the cover ALONE the moment it is cropped. --}}
            <div class="absolute right-3 top-3" data-hero-edit-cover>
                <x-image-cropper
                    name="bannerUpload"
                    :aspect-ratio="16 / 9"
                    :max-width="2560"
                    :remove-action="null"
                    :trigger-label="__('profile.hero.edit_cover')"
                    trigger-icon="ph-camera"
                    trigger-class="inline-flex items-center gap-1.5 rounded-full bg-white/90 px-3 py-1.5 text-xs font-medium text-text shadow-sm backdrop-blur transition hover:bg-white"
                    :show-local-preview="false"
                    stacked
                />
            </div>
        @endif
    </div>

    {{-- Identity row: overlapping avatar + name/code/type + status. --}}
    <div class="px-4 pb-5 sm:px-6">
        <div class="flex flex-col items-center text-center sm:-mt-2 sm:flex-row sm:items-end sm:gap-5 sm:text-left">
            {{-- AVATAR — overlaps the cover (negative margin), circular, ring.

                 `relative z-10` is LOAD-BEARING, not decoration. The cover above
                 is `position: relative` (it anchors the absolutely-positioned
                 "Edit cover" pill), and a positioned element paints in a LATER
                 phase than in-flow content (CSS 2.1 Appendix E: positioned
                 z-index:auto = step 8; the avatar, a static flex item, paints as
                 an inline-block = step 7). So without its own positioning the
                 avatar is painted UNDER the cover, and the ~48px it deliberately
                 overlaps is swallowed by the banner — DOM order does not save it.
                 Making the avatar positioned with a positive z-index lifts it to
                 step 9, above the cover. Applies to BOTH the image and the
                 initials fallback, and with or without a cover photo (the default
                 gradient is just as opaque). --}}
            <div class="relative z-10 -mt-12 shrink-0 sm:-mt-16">
                <span class="block h-24 w-24 overflow-hidden rounded-full border-4 border-white bg-surface shadow-md sm:h-28 sm:w-28">
                    @if ($avatarUrl)
                        <img
                            src="{{ $avatarUrl }}"
                            alt="{{ $name ?: __('profile.hero.avatar_alt') }}"
                            class="h-full w-full object-cover"
                            loading="lazy"
                        >
                    @else
                        <span class="flex h-full w-full items-center justify-center bg-brand-primary/15 text-2xl font-semibold text-brand-primary sm:text-3xl">
                            {{ $initials }}
                        </span>
                    @endif
                </span>

                @if ($editable)
                    {{-- AVATAR editor — the camera badge on the avatar itself. A
                         SEPARATE cropper on a SEPARATE Livewire property, so
                         changing the photo neither requires nor overwrites the
                         cover. 1:1 crop, because the avatar renders in a circle
                         and ApproximateAspectRatio(1) rejects anything else. --}}
                    {{-- Icon-only camera badge on the avatar. A TEXT pill here would
                         collide with the member's name, which stacks directly under
                         the avatar on mobile — hence trigger-label="" (icon only)
                         plus an aria-label, which is NOT the same as passing null
                         (null keeps the cropper's default "Choose image" copy). --}}
                    <div class="absolute -bottom-1 -right-1" data-hero-edit-avatar>
                        <x-image-cropper
                            name="avatarUpload"
                            :aspect-ratio="1"
                            :remove-action="null"
                            trigger-label=""
                            :trigger-aria-label="__('profile.hero.edit_photo')"
                            trigger-icon="ph-camera"
                            trigger-class="inline-flex h-8 w-8 items-center justify-center rounded-full border border-border bg-white text-text shadow-md transition hover:bg-surface"
                            :show-local-preview="false"
                            stacked
                        />
                    </div>
                @endif
            </div>

            {{-- Name + meta. --}}
            <div class="mt-3 min-w-0 flex-1 sm:mt-0 sm:pb-1">
                <div class="flex flex-col items-center gap-1.5 sm:flex-row sm:items-center sm:gap-2">
                    <h2 class="truncate text-xl font-bold text-text sm:text-2xl">{{ $name }}</h2>

                    {{-- Status indicator: verified badge OR under-review chip. --}}
                    @if ($isVerified)
                        <span class="inline-flex items-center gap-1 rounded-full bg-status-success/10 px-2.5 py-0.5 text-xs font-semibold text-status-success">
                            <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="currentColor" class="h-4 w-4" aria-hidden="true">
                                <path fill-rule="evenodd" d="M8.603 3.799A4.49 4.49 0 0 1 12 2.25c1.357 0 2.573.6 3.397 1.549a4.49 4.49 0 0 1 3.498 1.307 4.491 4.491 0 0 1 1.307 3.497A4.49 4.49 0 0 1 21.75 12a4.49 4.49 0 0 1-1.549 3.397 4.491 4.491 0 0 1-1.307 3.497 4.491 4.491 0 0 1-3.497 1.307A4.49 4.49 0 0 1 12 21.75a4.49 4.49 0 0 1-3.397-1.549 4.49 4.49 0 0 1-3.498-1.306 4.491 4.491 0 0 1-1.307-3.498A4.49 4.49 0 0 1 2.25 12c0-1.357.6-2.573 1.549-3.397a4.49 4.49 0 0 1 1.307-3.497 4.49 4.49 0 0 1 3.497-1.307Zm7.007 6.387a.75.75 0 1 0-1.22-.872l-3.236 4.53L9.53 12.22a.75.75 0 0 0-1.06 1.06l2.25 2.25a.75.75 0 0 0 1.14-.094l3.75-5.25Z" clip-rule="evenodd" />
                            </svg>
                            {{ __('profile.hero.verified') }}
                        </span>
                    @else
                        <span class="inline-flex items-center gap-1 rounded-full bg-status-warning/10 px-2.5 py-0.5 text-xs font-semibold text-status-warning">
                            <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" class="h-4 w-4" aria-hidden="true">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M12 6v6h4.5m4.5 0a9 9 0 1 1-18 0 9 9 0 0 1 18 0Z" />
                            </svg>
                            {{ __('profile.hero.pending') }}
                        </span>
                    @endif
                </div>

                <div class="mt-1 flex flex-col items-center gap-x-3 gap-y-0.5 text-sm text-text-muted sm:flex-row sm:items-center">
                    @if ($memberCode)
                        <span class="font-medium text-text">{{ $memberCode }}</span>
                    @endif
                    @if ($memberCode && $membershipTypeName)
                        <span class="hidden text-text-muted/50 sm:inline" aria-hidden="true">&middot;</span>
                    @endif
                    @if ($membershipTypeName)
                        <span>{{ $membershipTypeName }}</span>
                    @endif
                </div>
            </div>
        </div>

        @if ($editable && ($avatarUrl || $coverUrl))
            {{-- Remove actions. They live here rather than inside the two croppers
                 because the cropper renders its Remove NEXT TO its trigger, and both
                 triggers are overlays — a red "Remove" link would hang off the avatar
                 circle / over the cover art. Each button still targets ONE image:
                 removing the photo leaves the cover alone, and vice versa. --}}
            <div class="mt-4 flex flex-wrap items-center justify-center gap-x-4 gap-y-1 border-t border-border pt-3 sm:justify-start" data-hero-remove-actions>
                @if ($avatarUrl)
                    <button
                        type="button"
                        wire:click="removeAvatar"
                        wire:confirm="{{ __('Are you sure you want to remove this image?') }}"
                        class="text-xs font-semibold text-status-danger hover:underline"
                    >{{ __('profile.hero.remove_photo') }}</button>
                @endif
                @if ($coverUrl)
                    <button
                        type="button"
                        wire:click="removeBanner"
                        wire:confirm="{{ __('Are you sure you want to remove this image?') }}"
                        class="text-xs font-semibold text-status-danger hover:underline"
                    >{{ __('profile.hero.remove_cover') }}</button>
                @endif
            </div>
        @endif
    </div>
</section>
