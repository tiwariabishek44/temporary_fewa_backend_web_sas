<div class="border border-border p-4">
    <h3 class="font-semibold text-text">Logo</h3>
    <form wire:submit="saveLogo" class="mt-2 space-y-3">
        <input type="file" wire:model="logo" accept="image/png,image/jpeg" class="w-full max-w-full text-sm text-text" />
        @error('logo') <span class="text-status-danger text-xs">{{ $message }}</span> @enderror
        <button type="submit" class="bg-brand-primary text-white px-4 py-2 text-sm font-semibold hover:bg-brand-primary/90" wire:loading.attr="disabled">Upload</button>
    </form>
</div>
