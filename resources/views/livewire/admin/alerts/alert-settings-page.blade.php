<div class="md:p-6 md:max-w-3xl md:mx-auto space-y-6">
    {{-- MOBILE (md:hidden): house style header --}}
    <x-admin.mobile.header title="Alert settings"
        :eyebrow="__('nav.bottom.home')" :eyebrow-href="route('admin.dashboard')" />

    <div class="hidden md:block">
        <h1 class="text-2xl font-semibold text-text">Alert settings</h1>
        <p class="text-sm text-text-muted">Platform-wide configuration for the theft &amp; fraud alert module.</p>
    </div>

    <form wire:submit="save" class="space-y-6 bg-white border border-border rounded-lg p-6 shadow-sm">
        <fieldset class="space-y-3">
            <legend class="text-sm font-semibold text-text">Module</legend>
            <label class="inline-flex items-center gap-2 text-sm">
                <input type="checkbox" wire:model="enabled" class="rounded border-border">
                Module enabled
            </label>
            <label class="inline-flex items-center gap-2 text-sm">
                <input type="checkbox" wire:model="allowNationwide" class="rounded border-border">
                Allow nationwide reach
            </label>
        </fieldset>

        <fieldset class="space-y-3">
            <legend class="text-sm font-semibold text-text">Moderation</legend>
            <label class="block">
                <span class="text-sm text-text">Default moderation mode</span>
                <x-admin.select wire:model="moderationMode"
                        class="mt-1 block w-full px-3 py-2 border border-border rounded-md text-sm">
                    <option value="pre_moderated">Pre-moderated (admin approves before broadcast)</option>
                    <option value="post_moderated">Post-moderated (members post directly, admin can hide)</option>
                </x-admin.select>
            </label>
        </fieldset>

        <fieldset class="grid grid-cols-1 md:grid-cols-2 gap-4">
            <label class="block">
                <span class="text-sm font-medium text-text">Auto-archive after (days)</span>
                <input type="number" wire:model="archiveAfterDays" min="1" max="365"
                       class="mt-1 block w-full px-3 py-2 border border-border rounded-md text-sm">
            </label>
            <label class="block">
                <span class="text-sm font-medium text-text">Max photos per alert</span>
                <input type="number" wire:model="maxPhotosPerAlert" min="1" max="10"
                       class="mt-1 block w-full px-3 py-2 border border-border rounded-md text-sm">
            </label>
            <label class="block">
                <span class="text-sm font-medium text-text">Title max length</span>
                <input type="number" wire:model="titleMaxLength" min="30" max="300"
                       class="mt-1 block w-full px-3 py-2 border border-border rounded-md text-sm">
            </label>
            <label class="block">
                <span class="text-sm font-medium text-text">Body max length</span>
                <input type="number" wire:model="bodyMaxLength" min="100" max="5000"
                       class="mt-1 block w-full px-3 py-2 border border-border rounded-md text-sm">
            </label>
            <label class="block md:col-span-2">
                <span class="text-sm font-medium text-text">Critical alert vibration duration (ms)</span>
                <input type="range" wire:model.live="vibrationMs" min="1000" max="5000" step="100"
                       class="mt-1 block w-full">
                <span class="text-xs text-text-muted">{{ number_format($vibrationMs / 1000, 1) }} seconds</span>
            </label>
        </fieldset>

        <div class="flex items-center justify-end pt-2 border-t border-border">
            <button type="submit"
                    class="px-4 py-2 bg-status-danger text-white text-sm font-medium rounded-md hover:bg-status-danger/90">
                Save settings
            </button>
        </div>
    </form>
</div>
