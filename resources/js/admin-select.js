// Alpine data factories for the admin custom <select> components
// (<x-admin.select> single-value, <x-admin.multiselect> multi-value).
//
// Registered globally in bootstrap.js so they are defined BEFORE Alpine boots
// and remain available no matter when the component HTML appears — including
// when it is introduced by a Livewire partial update (e.g. a tab/modal that is
// lazily rendered after the initial page load). Registering inside the
// component's own @push('scripts') only works for components present on the
// first full-page render, so it lived here instead.
//
// The native <select> stays the single source of truth (carries wire:model and
// all attributes); the custom button + popup mirror it and dispatch a native
// `change` event on choose so wire:model / wire:change fire with zero controller
// changes. The popup always opens directly BELOW the control (top-full).

// Visually hide the native <select> (the custom UI replaces it). We re-apply this
// after every Livewire morph: when a dependent select's options/disabled state are
// re-rendered (e.g. cascading province→district), Livewire's morph restores the
// server HTML and strips this JS-added class, making the native control reappear.
function hideNative(native) {
    if (!native) return;
    native.classList.add('sr-only');
    native.setAttribute('aria-hidden', 'true');
    native.setAttribute('tabindex', '-1');
}

// Re-hide + re-sync every admin select on the page. Called from a single global
// Livewire `morph.updated` hook (registered in bootstrap.js) so it runs once per
// morph cycle regardless of how many selects exist — a per-instance Livewire hook
// can't be unregistered and would accumulate. Handles cascading dropdowns whose
// options/disabled state are re-rendered by a sibling's wire:model.live.
export function rehydrateAdminSelects() {
    if (!window.Alpine) return;
    document.querySelectorAll('select[x-ref="native"]').forEach((native) => {
        hideNative(native);
        const root = native.closest('[x-data]');
        if (!root) return;
        const data = window.Alpine.$data(root);
        if (data && typeof data.syncMeta === 'function') data.syncMeta();
    });
}

export function adminSelect() {
    return {
        open: false,
        value: '',
        options: [],
        disabled: false,

        init() {
            const native = this.$refs.native;
            if (!native) return;
            this.readOptions();
            this.value = native.value;
            this.disabled = native.disabled;
            // Hide the native select now that the custom UI is live (progressive
            // enhancement: it was visible + functional before Alpine booted).
            hideNative(native);
            // External updates (Livewire re-render / programmatic change) re-sync.
            native.addEventListener('change', () => this.syncFromNative());
        },

        readOptions() {
            const native = this.$refs.native;
            this.options = Array.prototype.map.call(native.options, (o) => ({
                value: o.value,
                label: o.textContent.trim(),
                selected: o.selected,
            }));
        },

        // Re-read option list + current value so the button always mirrors the
        // select (labels/values may change on Livewire re-render).
        syncFromNative() {
            const native = this.$refs.native;
            if (!native) return;
            this.readOptions();
            this.value = native.value;
            this.disabled = native.disabled;
        },

        // Lightweight post-morph sync (from the global morph.updated hook): refresh
        // ONLY the scalar state shown on the closed button. Deliberately does NOT
        // reassign this.options — doing that from outside Alpine's normal tick tears
        // down the x-for and throws transient "opt is not defined". The full option
        // list re-reads lazily in toggle() when the user opens the dropdown.
        syncMeta() {
            const native = this.$refs.native;
            if (!native) return;
            this.value = native.value;
            this.disabled = native.disabled;
        },

        get label() {
            const match = this.options.find((o) => o.value === this.value);
            if (match) return match.label;
            return this.options.length ? this.options[0].label : '';
        },

        toggle() {
            if (this.disabled) return;
            if (!this.open) this.syncFromNative();
            this.open = !this.open;
        },

        close() {
            this.open = false;
        },

        choose(val) {
            const native = this.$refs.native;
            native.value = val;
            this.value = val;
            // Fire a native change so wire:model.live (and any listeners) react.
            native.dispatchEvent(new Event('change', { bubbles: true }));
            this.close();
        },
    };
}

export function adminMultiselect() {
    return {
        open: false,
        options: [],
        disabled: false,

        init() {
            const native = this.$refs.native;
            if (!native) return;
            this.readOptions();
            this.disabled = native.disabled;
            hideNative(native);
            native.addEventListener('change', () => this.readOptions());
        },

        readOptions() {
            const native = this.$refs.native;
            this.options = Array.prototype.map.call(native.options, (o) => ({
                value: o.value,
                label: o.textContent.trim(),
                selected: o.selected,
            }));
        },

        syncFromNative() {
            const native = this.$refs.native;
            if (!native) return;
            this.readOptions();
            this.disabled = native.disabled;
        },

        // Lightweight post-morph sync (see adminSelect.syncMeta). Avoids reassigning
        // this.options (which would break the x-for). Refreshes the disabled state and,
        // when the option count is unchanged, the selection flags IN PLACE so the
        // button label stays correct. A changed option set re-reads on next open().
        syncMeta() {
            const native = this.$refs.native;
            if (!native) return;
            this.disabled = native.disabled;
            if (this.options.length === native.options.length) {
                for (let i = 0; i < this.options.length; i++) {
                    this.options[i].selected = native.options[i].selected;
                }
            }
        },

        get selectedCount() {
            return this.options.filter((o) => o.selected).length;
        },

        get label() {
            const chosen = this.options.filter((o) => o.selected);
            // i18n strings come from data-* on the root element (Blade renders them
            // with __()), with English fallbacks for safety.
            const ds = (this.$root && this.$root.dataset) || {};
            if (!chosen.length) return ds.placeholder || 'Select options';
            if (chosen.length <= 2) {
                return chosen.map((o) => o.label).join(', ');
            }
            return chosen.length + ' ' + (ds.selectedSuffix || 'selected');
        },

        toggle() {
            if (this.disabled) return;
            if (!this.open) this.syncFromNative();
            this.open = !this.open;
        },

        close() {
            this.open = false;
        },

        toggleOption(i) {
            const native = this.$refs.native;
            const opt = native.options[i];
            if (!opt) return;
            opt.selected = !opt.selected;
            // Fire a native change so wire:model (array) and listeners react.
            native.dispatchEvent(new Event('change', { bubbles: true }));
            this.readOptions();
        },
    };
}
