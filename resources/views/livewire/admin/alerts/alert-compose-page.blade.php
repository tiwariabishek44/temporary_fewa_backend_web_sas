<div class="md:p-6 md:max-w-3xl md:mx-auto space-y-6">
    {{-- MOBILE (md:hidden): house style header --}}
    <x-admin.mobile.header title="Compose alert"
        :eyebrow="__('nav.bottom.home')" :eyebrow-href="route('admin.dashboard')" />

    <div class="hidden md:block">
        <h1 class="text-2xl font-semibold text-text">Compose alert</h1>
        <p class="text-sm text-text-muted">Authored alerts go live immediately and broadcast a push notification to all members.</p>
    </div>

    <form wire:submit="publish" class="space-y-4 bg-white border border-border rounded-lg p-6 shadow-sm">
        <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
            <label class="block">
                <span class="text-sm font-medium text-text">Category</span>
                <x-admin.select wire:model="category"
                        class="mt-1 block w-full px-3 py-2 border border-border rounded-md text-sm">
                    @foreach ($categories as $cat)
                        <option value="{{ $cat['key'] }}">{{ $cat['label_en'] }}</option>
                    @endforeach
                </x-admin.select>
            </label>
            <label class="block">
                <span class="text-sm font-medium text-text">Severity</span>
                <x-admin.select wire:model="severity"
                        class="mt-1 block w-full px-3 py-2 border border-border rounded-md text-sm">
                    <option value="alert">Alert (loud, vibration, bypass DND)</option>
                    <option value="normal">Normal</option>
                </x-admin.select>
            </label>
        </div>


        <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
            <label class="block">
                <span class="text-sm font-medium text-text">Title (English) <span class="text-status-danger">*</span></span>
                <input type="text" wire:model="titleEn"
                       class="mt-1 block w-full px-3 py-2 border border-border rounded-md text-sm"
                       maxlength="120" required>
                @error('titleEn') <span class="text-xs text-status-danger">{{ $message }}</span> @enderror
            </label>
            <label class="block">
                <span class="text-sm font-medium text-text">शीर्षक (नेपाली) <span class="text-status-danger">*</span></span>
                <input type="text" wire:model="titleNe"
                       class="mt-1 block w-full px-3 py-2 border border-border rounded-md text-sm"
                       maxlength="120" required>
                @error('titleNe') <span class="text-xs text-status-danger">{{ $message }}</span> @enderror
            </label>
            @if ($koActive)
            <label class="block">
                <span class="text-sm font-medium text-text">Title (한국어)</span>
                <input type="text" wire:model="titleKo"
                       class="mt-1 block w-full px-3 py-2 border border-border rounded-md text-sm"
                       maxlength="120">
                @error('titleKo') <span class="text-xs text-status-danger">{{ $message }}</span> @enderror
            </label>
            @endif
        </div>

        <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
            <label class="block">
                <span class="text-sm font-medium text-text">Body (English) <span class="text-status-danger">*</span></span>
                <textarea wire:model="bodyEn" rows="4"
                          class="mt-1 block w-full px-3 py-2 border border-border rounded-md text-sm" required></textarea>
                @error('bodyEn') <span class="text-xs text-status-danger">{{ $message }}</span> @enderror
            </label>
            <label class="block">
                <span class="text-sm font-medium text-text">विवरण (नेपाली) <span class="text-status-danger">*</span></span>
                <textarea wire:model="bodyNe" rows="4"
                          class="mt-1 block w-full px-3 py-2 border border-border rounded-md text-sm" required></textarea>
                @error('bodyNe') <span class="text-xs text-status-danger">{{ $message }}</span> @enderror
            </label>
            @if ($koActive)
            <label class="block">
                <span class="text-sm font-medium text-text">Body (한국어)</span>
                <textarea wire:model="bodyKo" rows="4"
                          class="mt-1 block w-full px-3 py-2 border border-border rounded-md text-sm"></textarea>
                @error('bodyKo') <span class="text-xs text-status-danger">{{ $message }}</span> @enderror
            </label>
            @endif
        </div>

        <div class="grid grid-cols-1 md:grid-cols-3 gap-4">
            <label class="block">
                <span class="text-sm font-medium text-text">Latitude</span>
                <input type="number" step="0.0000001" wire:model="latitude"
                       class="mt-1 block w-full px-3 py-2 border border-border rounded-md text-sm">
            </label>
            <label class="block">
                <span class="text-sm font-medium text-text">Longitude</span>
                <input type="number" step="0.0000001" wire:model="longitude"
                       class="mt-1 block w-full px-3 py-2 border border-border rounded-md text-sm">
            </label>
            <label class="block">
                <span class="text-sm font-medium text-text">Address / landmark</span>
                <input type="text" wire:model="addressText"
                       class="mt-1 block w-full px-3 py-2 border border-border rounded-md text-sm" maxlength="255">
            </label>
        </div>

        <div class="flex items-center gap-3">
            <label class="inline-flex items-center gap-2 text-sm">
                <input type="checkbox" wire:model.live="showPhone" class="rounded border-border">
                Show contact phone on alert
            </label>
            @if ($showPhone)
                <input type="tel" wire:model="contactPhone" placeholder="+977..."
                       class="px-3 py-2 border border-border rounded-md text-sm">
            @endif
        </div>

        <div class="flex items-center justify-end gap-3 pt-2 border-t border-border">
            <a href="{{ route('admin.alerts.index') }}" class="px-4 py-2 text-sm text-text-muted hover:text-text">Cancel</a>
            <button type="submit"
                    class="px-4 py-2 bg-status-danger text-white text-sm font-medium rounded-md hover:bg-status-danger/90">
                Publish &amp; broadcast
            </button>
        </div>
    </form>
</div>
