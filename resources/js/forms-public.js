/**
 * Public form generator — vanilla JS for the anonymous /forms/{slug} page.
 *
 * No Alpine/Livewire on public pages (the public layout ships only this app.js
 * bundle — see memory reference_public_pages_no_alpine). Drives:
 *   1. the location cascade (province → district → local level) via the public
 *      JSON endpoints declared as data-* attributes on the location wrapper, and
 *   2. a lightweight file-input preview.
 *
 * Everything is wired from data-* hooks so the Blade partials stay logic-free.
 */

function buildOption(item, selectedValue) {
    const option = document.createElement('option');
    option.value = item.id;
    option.textContent = item.name;
    if (selectedValue && String(selectedValue) === String(item.id)) {
        option.selected = true;
    }
    return option;
}

function resetSelect(select, placeholder) {
    if (!select) return;
    select.innerHTML = '';
    const blank = document.createElement('option');
    blank.value = '';
    blank.textContent = placeholder;
    select.appendChild(blank);
}

async function fetchItems(url, params) {
    const query = new URLSearchParams(params).toString();
    const response = await fetch(`${url}?${query}`, {
        headers: { Accept: 'application/json' },
        credentials: 'same-origin',
    });
    if (!response.ok) {
        return [];
    }
    const data = await response.json();
    return Array.isArray(data.items) ? data.items : [];
}

function initLocation(wrapper) {
    const districtsUrl = wrapper.dataset.districtsUrl;
    const localLevelsUrl = wrapper.dataset.localLevelsUrl;

    const province = wrapper.querySelector('[data-location-role="province"]');
    const district = wrapper.querySelector('[data-location-role="district"]');
    const local = wrapper.querySelector('[data-location-role="local_level"]');

    const districtPlaceholder = district ? district.querySelector('option')?.textContent || 'District' : 'District';
    const localPlaceholder = local ? local.querySelector('option')?.textContent || 'Local Level' : 'Local Level';

    async function loadDistricts(provinceId, preselect) {
        if (!district) return;
        resetSelect(district, districtPlaceholder);
        resetSelect(local, localPlaceholder);
        if (!provinceId) return;

        const items = await fetchItems(districtsUrl, { province: provinceId });
        items.forEach((item) => district.appendChild(buildOption(item, preselect)));

        // If an old-input district was preselected, cascade into local levels.
        if (preselect && district.value) {
            await loadLocalLevels(district.value, local ? local.dataset.selected : null);
        }
    }

    async function loadLocalLevels(districtId, preselect) {
        if (!local) return;
        resetSelect(local, localPlaceholder);
        if (!districtId) return;

        const items = await fetchItems(localLevelsUrl, { district: districtId });
        items.forEach((item) => local.appendChild(buildOption(item, preselect)));
    }

    if (province) {
        province.addEventListener('change', () => loadDistricts(province.value, null));
    }
    if (district) {
        district.addEventListener('change', () => loadLocalLevels(district.value, null));
    }

    // Re-hydrate the cascade after a validation round-trip (old input). The
    // province <select> keeps its selected value server-side; repopulate the
    // dependent selects to match.
    if (province && province.value) {
        loadDistricts(province.value, district ? district.dataset.selected : null);
    }
}

function initFilePreview(input) {
    const preview = input.parentElement.querySelector('[data-forms-file-preview]');
    if (!preview) return;

    input.addEventListener('change', () => {
        preview.innerHTML = '';
        const files = Array.from(input.files || []);
        if (files.length === 0) {
            preview.classList.add('hidden');
            return;
        }
        preview.classList.remove('hidden');
        preview.classList.add('flex');

        files.forEach((file) => {
            const chip = document.createElement('span');
            chip.className =
                'inline-flex items-center gap-1 rounded border border-border bg-surface px-2 py-1 text-xs text-text-muted';
            const sizeKb = Math.max(1, Math.round(file.size / 1024));
            chip.textContent = `${file.name} (${sizeKb} KB)`;
            preview.appendChild(chip);
        });
    });
}

/**
 * Conditional/dynamic fields engine (vanilla — no Alpine on public pages).
 *
 * Each field is wrapped in `[data-form-field][data-field-key]`. A conditional
 * field additionally carries:
 *   - data-condition-source   = the controlling field's key
 *   - data-condition-operator = "filled" | "equals"
 *   - data-condition-value    = (equals only) the value to compare against
 *
 * On load and on every input/change inside the form, we evaluate each conditional
 * field's rule against the live value of its source control, then show/hide it
 * (toggling the `hidden` attribute). Hidden fields' inputs are CLEARED so a stale
 * value can't be carried over (the server also excludes them, but clearing avoids
 * confusing carry-over). Source types text/select/radio/checkbox/location all work
 * because we read every named control under the source wrapper.
 */
function initConditionalFields(form) {
    const conditionalWrappers = Array.from(
        form.querySelectorAll('[data-form-field][data-condition-source]'),
    );
    if (conditionalWrappers.length === 0) return;

    // Resolve the current value(s) of the source field identified by `key`.
    // Returns an array of the selected/entered string values (checkbox groups
    // yield multiple; unchecked radio/checkbox yield none).
    const sourceValues = (key) => {
        const wrapper = form.querySelector(`[data-form-field][data-field-key="${cssEscape(key)}"]`);
        if (!wrapper) return [];

        const controls = Array.from(wrapper.querySelectorAll('input, select, textarea'));
        const values = [];
        controls.forEach((control) => {
            if (control.type === 'checkbox' || control.type === 'radio') {
                if (control.checked) values.push(control.value);
            } else if (control.value !== '' && control.value != null) {
                values.push(control.value);
            }
        });
        return values;
    };

    const conditionMet = (wrapper) => {
        const sourceKey = wrapper.dataset.conditionSource;
        const operator = wrapper.dataset.conditionOperator || 'filled';
        const values = sourceValues(sourceKey);

        if (operator === 'equals') {
            const expected = wrapper.dataset.conditionValue ?? '';
            return values.some((v) => String(v) === String(expected));
        }
        // "filled": any non-empty value present.
        return values.length > 0;
    };

    const clearInputs = (wrapper) => {
        wrapper.querySelectorAll('input, select, textarea').forEach((control) => {
            if (control.type === 'checkbox' || control.type === 'radio') {
                control.checked = false;
            } else {
                control.value = '';
            }
            // A hidden file input also leaves its preview chip stale (set by
            // initFilePreview, which only repaints on the input's own change —
            // and clearing `.value` programmatically fires no event). Wipe the
            // associated [data-forms-file-preview] so no old filename lingers.
            if (control.type === 'file') {
                const preview = control.parentElement?.querySelector('[data-forms-file-preview]');
                if (preview) {
                    preview.innerHTML = '';
                    preview.classList.add('hidden');
                    preview.classList.remove('flex');
                }
            }
        });
    };

    // One scan over every conditional wrapper; returns whether any wrapper's
    // visibility actually flipped this pass.
    const scanOnce = () => {
        let changed = false;
        conditionalWrappers.forEach((wrapper) => {
            const shouldHide = !conditionMet(wrapper);
            if (wrapper.hidden !== shouldHide) {
                if (shouldHide) clearInputs(wrapper);
                wrapper.hidden = shouldHide;
                changed = true;
            }
        });
        return changed;
    };

    // Converge loop: a chain (C depends on B, B depends on A) can need several
    // passes when wrappers sit out of dependency order in the DOM. Clearing B's
    // input must propagate to C within the SAME user event — but clearing
    // `.value` fires no event, so a single ordered scan could leave C visible
    // against B's pre-clearing value until the next interaction. Re-scan until a
    // full pass produces no change. Cap iterations so a pathological A↔B cycle
    // can't infinite-loop (it settles into a stable or alternating state and we
    // stop at the bound).
    const applyAll = () => {
        const maxIterations = conditionalWrappers.length + 1;
        let i = 0;
        while (scanOnce() && i < maxIterations) {
            i += 1;
        }
    };

    // Re-evaluate on any change within the form (covers source edits, and a
    // source that is itself revealed/hidden by another condition).
    form.addEventListener('input', applyAll);
    form.addEventListener('change', applyAll);

    applyAll();
}

/**
 * Minimal CSS.escape fallback for attribute-selector building. Field keys are
 * snake_case ([a-z0-9_]) by construction, but escape defensively.
 */
function cssEscape(value) {
    if (window.CSS && typeof window.CSS.escape === 'function') {
        return window.CSS.escape(value);
    }
    return String(value).replace(/["\\\]]/g, '\\$&');
}

export function initFormsPublic() {
    document.querySelectorAll('[data-forms-location]').forEach(initLocation);
    document.querySelectorAll('[data-forms-file-input]').forEach(initFilePreview);
    document.querySelectorAll('form[data-forms-public]').forEach(initConditionalFields);
}

// Auto-init once the DOM is ready (the public page is server-rendered).
if (typeof document !== 'undefined') {
    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', initFormsPublic);
    } else {
        initFormsPublic();
    }
}
