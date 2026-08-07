@section('title', __('ncda_business_directory.admin.create_title'))

<div class="space-y-6 p-4 max-w-3xl">
    <div>
        <h1 class="text-xl font-semibold text-text">{{ __('ncda_business_directory.admin.create_title') }}</h1>
        <p class="text-sm text-text-muted">{{ __('ncda_business_directory.admin.create_subtitle') }}</p>
    </div>

    <form wire:submit.prevent="submit" class="space-y-4 border border-border bg-white p-6">
        {{-- Owner picker --}}
        <div>
            <label class="block text-xs font-semibold uppercase tracking-wide text-text-muted mb-1" for="userId">
                {{ __('ncda_business_directory.admin.create_owner_label') }}
            </label>
            <x-admin.select id="userId" wire:model.live="userId"
                    class="w-full border border-border bg-surface px-3 py-2 text-sm focus:border-brand-primary focus:outline-none focus:ring-2 focus:ring-brand-primary/40"
                    data-testid="owner-picker">
                <option value="">{{ __('ncda_business_directory.admin.create_owner_placeholder') }}</option>
                @foreach ($eligibleUsers as $u)
                    <option value="{{ $u->id }}">{{ $u->name }} — {{ $u->email }}</option>
                @endforeach
            </x-admin.select>
            <p class="text-xs text-text-muted mt-1">{{ $ownerPickerMembersOnly ? __('ncda_business_directory.admin.create_owner_help_members') : __('ncda_business_directory.admin.create_owner_help_open') }}</p>
            @if ($eligibleUsers->isEmpty())
                <p class="text-sm text-text-muted mt-2">{{ __('ncda_business_directory.admin.create_no_eligible_users') }}</p>
            @endif
            @error('userId')
                <p class="text-status-danger text-sm mt-1">{{ $message }}</p>
            @enderror
        </div>

        <x-ncda-business-directory.listing-form-fields
            :locationDepth="$locationDepth"
            :gpsEnabled="$gpsEnabled"
            :definitions="$definitions"
            :provinceId="$province_id"
            :districtId="$district_id"
            :gpsLat="$gps_lat"
            :gpsLng="$gps_lng" />

        {{-- Fixed business identity images (banner + profile/logo) --}}
        <div class="grid gap-4 sm:grid-cols-2">
            <div>
                <label class="block text-sm font-medium text-text">
                    {{ __('ncda_business_directory.member.banner_image_label') }}
                </label>
                @if ($banner_image)
                    <img src="{{ $banner_image->temporaryUrl() }}" alt="" class="mt-2 aspect-[4/1] w-full object-cover" />
                @endif
                <input type="file" accept="image/*" wire:model="banner_image" class="mt-2 block w-full text-sm" />
                <div wire:loading wire:target="banner_image" class="mt-1 text-xs text-text-muted">
                    {{ __('ncda_business_directory.member.image_uploading') }}
                </div>
                @error('banner_image') <p class="mt-1 text-xs text-status-danger">{{ $message }}</p> @enderror
            </div>
            <div>
                <label class="block text-sm font-medium text-text">
                    {{ __('ncda_business_directory.member.profile_image_label') }}
                </label>
                @if ($profile_image)
                    <img src="{{ $profile_image->temporaryUrl() }}" alt="" class="mt-2 h-24 w-24 rounded-full object-cover" />
                @endif
                <input type="file" accept="image/*" wire:model="profile_image" class="mt-2 block w-full text-sm" />
                <div wire:loading wire:target="profile_image" class="mt-1 text-xs text-text-muted">
                    {{ __('ncda_business_directory.member.image_uploading') }}
                </div>
                @error('profile_image') <p class="mt-1 text-xs text-status-danger">{{ $message }}</p> @enderror
            </div>
        </div>

        <div class="flex justify-end">
            <button type="submit"
                    class="bg-brand-primary px-4 py-2 text-sm font-semibold text-white hover:opacity-90"
                    data-testid="submit-create">
                {{ __('ncda_business_directory.admin.create_button') }}
            </button>
        </div>
    </form>
</div>
