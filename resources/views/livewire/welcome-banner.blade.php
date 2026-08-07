<div class="w-full rounded-2xl border border-emerald-500/20 bg-emerald-500/10 p-6 text-center">
    <p class="text-sm uppercase tracking-[0.2em] text-emerald-300">Livewire Ready</p>
    <p class="mt-2 text-lg font-medium text-emerald-100">Interactively increment without page reloads.</p>
    <div class="mt-4 inline-flex items-center gap-3 rounded-full bg-emerald-500/20 px-6 py-2 text-emerald-100">
        <span class="text-sm font-semibold">Count: {{ $count }}</span>
        <button wire:click="increment" class="rounded-full bg-emerald-400 px-3 py-1 text-xs font-semibold uppercase tracking-widest text-emerald-950 transition hover:bg-emerald-300">
            Add
        </button>
    </div>
</div>
