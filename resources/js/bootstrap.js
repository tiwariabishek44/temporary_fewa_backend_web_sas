import axios from 'axios';
import focus from '@alpinejs/focus';
import { imageCropper } from './image-cropper.js';
import { adminSelect, adminMultiselect, rehydrateAdminSelects } from './admin-select.js';

window.axios = axios;

window.axios.defaults.headers.common['X-Requested-With'] = 'XMLHttpRequest';

document.addEventListener('alpine:init', () => {
    window.Alpine.plugin(focus);
    window.Alpine.data('imageCropper', imageCropper);
    // Custom admin <select> components — registered globally so they survive
    // being introduced via a Livewire partial update (lazy tabs/modals).
    window.Alpine.data('adminSelect', adminSelect);
    window.Alpine.data('adminMultiselect', adminMultiselect);
});

// After every Livewire DOM morph, re-hide the native <select> and re-sync the
// custom UI. Livewire's morph restores the server HTML for re-rendered fields
// (e.g. cascading province→district), which strips the JS-added `sr-only` and
// updates options/disabled — so the native control would otherwise reappear and
// the button would show stale options. A single global hook covers all instances.
document.addEventListener('livewire:init', () => {
    if (window.Livewire && typeof window.Livewire.hook === 'function') {
        window.Livewire.hook('morph.updated', () => rehydrateAdminSelects());
    }
});
