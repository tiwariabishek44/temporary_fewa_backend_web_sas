<div class="p-6 border border-border">
    <h2 class="text-lg font-medium text-text mb-1">{{ __('settings.visibility.heading') }}</h2>
    <p class="text-sm text-text-muted mb-6">{{ __('settings.visibility.subheading') }}</p>

    @if ($recallEnabled)
        <fieldset class="mb-6">
            <legend class="text-sm font-medium text-text mb-2">{{ __('settings.visibility.recall_label') }}</legend>
            <label class="flex items-center gap-2 mb-1">
                <input type="radio" wire:model="recallScope" value="registered" class="text-brand-primary focus:ring-brand-primary"/>
                <span class="text-text">{{ __('settings.visibility.scope_registered') }}</span>
            </label>
            <label class="flex items-center gap-2">
                <input type="radio" wire:model="recallScope" value="members_only" class="text-brand-primary focus:ring-brand-primary"/>
                <span class="text-text">{{ __('settings.visibility.scope_members_only') }}</span>
            </label>
        </fieldset>
    @endif

    <fieldset class="mb-6">
        <legend class="text-sm font-medium text-text mb-2">{{ __('settings.visibility.business_directory_label') }}</legend>
        <label class="flex items-center gap-2 mb-1">
            <input type="radio" wire:model="businessDirectoryScope" value="registered" class="text-brand-primary focus:ring-brand-primary"/>
            <span class="text-text">{{ __('settings.visibility.scope_registered') }}</span>
        </label>
        <label class="flex items-center gap-2">
            <input type="radio" wire:model="businessDirectoryScope" value="members_only" class="text-brand-primary focus:ring-brand-primary"/>
            <span class="text-text">{{ __('settings.visibility.scope_members_only') }}</span>
        </label>
    </fieldset>

    <div class="flex justify-end">
        <button type="button" wire:click="save" class="btn-primary">{{ __('settings.visibility.save') }}</button>
    </div>
</div>
