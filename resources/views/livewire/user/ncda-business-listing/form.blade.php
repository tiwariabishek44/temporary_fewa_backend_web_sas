@php($titleKey = $listing
    ? ($readonly ? 'ncda_business_directory.member.title_unlisted' : 'ncda_business_directory.member.title_existing')
    : 'ncda_business_directory.member.title_empty')

@section('title', __($titleKey))

<div class="p-4 max-w-3xl space-y-6">
    @if (session('status'))
        <div class="border-l-4 border-emerald-500 bg-emerald-50 px-4 py-3 text-sm text-emerald-800">
            {{ session('status') }}
        </div>
    @endif

    {{-- State banner --}}
    @if ($listing)
        @if ($listing->isPending())
            <div class="border-l-4 border-amber-500 bg-amber-50 px-4 py-3 text-sm text-amber-800">
                <strong>{{ __('ncda_business_directory.member.banner_pending_title') }}</strong>
                <p>{{ __('ncda_business_directory.member.banner_pending_body') }}</p>
            </div>
        @elseif ($listing->isRejected())
            <div class="border-l-4 border-rose-500 bg-rose-50 px-4 py-3 text-sm text-rose-800">
                <strong>{{ __('ncda_business_directory.member.banner_rejected_title') }}</strong>
                <p>{{ $listing->reject_reason ?: __('ncda_business_directory.member.banner_rejected_default_reason') }}</p>
            </div>
        @elseif ($listing->isUnlisted())
            <div class="border-l-4 border-slate-500 bg-slate-50 px-4 py-3 text-sm text-slate-700">
                <strong>{{ __('ncda_business_directory.member.banner_unlisted_title') }}</strong>
                <p>{{ $listing->unlist_reason ?: __('ncda_business_directory.member.banner_unlisted_default_reason') }}</p>
            </div>
        @elseif ($listing->isActive())
            <div class="border-l-4 border-emerald-500 bg-emerald-50 px-4 py-3 text-sm text-emerald-800">
                <strong>{{ __('ncda_business_directory.member.banner_active_title') }}</strong>
                <p>{{ __('ncda_business_directory.member.banner_active_body') }}</p>
            </div>
        @endif
    @endif

    <form wire:submit.prevent="submit" class="space-y-4 border border-border bg-white p-6">
        <fieldset @disabled($readonly) class="space-y-4">
            {{-- Fixed business identity images (banner + profile/logo) --}}
            <div class="grid gap-4 sm:grid-cols-2">
                <div>
                    <label class="block text-sm font-medium text-slate-700">
                        {{ __('ncda_business_directory.member.banner_image_label') }}
                    </label>
                    @php($currentBanner = $listing?->banner_path ? \Illuminate\Support\Facades\Storage::disk('public')->url($listing->banner_path) : null)
                    @if ($banner_image)
                        <img src="{{ $banner_image->temporaryUrl() }}" alt="" class="mt-2 aspect-[4/1] w-full rounded object-cover" />
                    @elseif ($currentBanner)
                        <img src="{{ $currentBanner }}" alt="" class="mt-2 aspect-[4/1] w-full rounded object-cover" />
                    @endif
                    {{-- Cropper enhances this input (aspect 4:1). The plain
                         wire:model upload still works if JS/Vite is unavailable. --}}
                    <input type="file" accept="image/*" wire:model="banner_image"
                           data-image-cropper data-cropper-aspect="4" data-cropper-target="banner_image"
                           @disabled($readonly) class="mt-2 block w-full text-sm" />
                    <div wire:loading wire:target="banner_image" class="mt-1 text-xs text-slate-500">
                        {{ __('ncda_business_directory.member.image_uploading') }}
                    </div>
                    @error('banner_image') <p class="mt-1 text-xs text-rose-600">{{ $message }}</p> @enderror
                </div>

                <div>
                    <label class="block text-sm font-medium text-slate-700">
                        {{ __('ncda_business_directory.member.profile_image_label') }}
                    </label>
                    @php($currentProfile = $listing?->profile_image_path ? \Illuminate\Support\Facades\Storage::disk('public')->url($listing->profile_image_path) : null)
                    @if ($profile_image)
                        <img src="{{ $profile_image->temporaryUrl() }}" alt="" class="mt-2 h-24 w-24 rounded-full object-cover" />
                    @elseif ($currentProfile)
                        <img src="{{ $currentProfile }}" alt="" class="mt-2 h-24 w-24 rounded-full object-cover" />
                    @endif
                    {{-- Cropper enhances this input (aspect 1:1). The plain
                         wire:model upload still works if JS/Vite is unavailable. --}}
                    <input type="file" accept="image/*" wire:model="profile_image"
                           data-image-cropper data-cropper-aspect="1" data-cropper-target="profile_image"
                           @disabled($readonly) class="mt-2 block w-full text-sm" />
                    <div wire:loading wire:target="profile_image" class="mt-1 text-xs text-slate-500">
                        {{ __('ncda_business_directory.member.image_uploading') }}
                    </div>
                    @error('profile_image') <p class="mt-1 text-xs text-rose-600">{{ $message }}</p> @enderror
                </div>
            </div>

            <x-ncda-business-directory.listing-form-fields
                :locationDepth="$locationDepth"
                :gpsEnabled="$gpsEnabled"
                :definitions="$definitions"
                :provinceId="$province_id"
                :districtId="$district_id"
                :readonly="$readonly"
                :gpsLat="$gps_lat"
                :gpsLng="$gps_lng" />
        </fieldset>

        @unless ($readonly)
            <div class="flex justify-end">
                <button type="submit"
                        class="bg-brand-primary px-4 py-2 text-sm font-semibold text-white hover:opacity-90">
                    @if ($listing === null)
                        {{ __('ncda_business_directory.member.action_submit') }}
                    @elseif ($listing->isRejected())
                        {{ __('ncda_business_directory.member.action_resubmit') }}
                    @else
                        {{ __('ncda_business_directory.member.action_save') }}
                    @endif
                </button>
            </div>
        @endunless
    </form>
</div>
