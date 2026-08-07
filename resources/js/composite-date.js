/**
 * Composite day/month/year date widget — vanilla JS, no Alpine/Livewire.
 *
 * Handles:
 *  1. AD day-count pruning: on year or month change, rebuild the day <select>
 *     to the real count (using `new Date(y, m, 0).getDate()`), clamping the
 *     current selection to the max, and keeping the hidden canonical [date]
 *     input in sync as 'YYYY-MM-DD'.
 *  2. BS day-count pruning: reads window.__bsCalendar.monthDays[y][m] (loaded
 *     from the #bs-calendar-data <script type="application/json"> block emitted
 *     by the _bs-calendar-data partial).
 *  3. Toggle switch (mode=toggle): swaps visible group + updates [data-cd-calendar].
 *
 * Data hooks (set by the Blade component — never use class selectors here):
 *  data-composite-date        Root wrapper (value = $name).
 *  data-cd-calendar           Hidden input tracking active calendar.
 *  data-cd-toggle             Container holding the AD/BS buttons.
 *  data-cd-toggle-btn="ad"    AD toggle button.
 *  data-cd-toggle-btn="bs"    BS toggle button.
 *  data-cd-ad-group           AD selects wrapper.
 *  data-cd-ad-y               AD year <select>  (no name, not submitted).
 *  data-cd-ad-m               AD month <select> (no name, not submitted).
 *  data-cd-ad-d               AD day <select>   (no name, not submitted).
 *  data-cd-ad-canonical       Hidden <input name="[date]"> kept in sync.
 *  data-cd-bs-group           BS selects wrapper.
 *  data-cd-bs-y               BS year  <select> (submitted as [bs][y]).
 *  data-cd-bs-m               BS month <select> (submitted as [bs][m]).
 *  data-cd-bs-d               BS day   <select> (submitted as [bs][d]).
 */

/** Parse and cache the BS calendar data from the injected JSON block. */
const getBsCalendar = (() => {
    let cached = null;

    return () => {
        if (cached !== null) {
            return cached;
        }

        const el = document.getElementById('bs-calendar-data');
        if (!el) {
            return null;
        }

        try {
            cached = JSON.parse(el.textContent || '');
            // Also expose on window for any other consumers.
            if (typeof window !== 'undefined' && !window.__bsCalendar) {
                window.__bsCalendar = cached;
            }
        } catch (e) {
            console.warn('[composite-date] Failed to parse #bs-calendar-data JSON', e);
            return null;
        }

        return cached;
    };
})();

/**
 * Return the number of days in an AD month (m is 1-based).
 * `new Date(year, month, 0).getDate()` exploits JS Date overflow:
 * day-0 of month M = last day of month M-1.
 *
 * @param {number} year
 * @param {number} month  1-based
 * @returns {number|null}
 */
function adDaysInMonth(year, month) {
    if (!year || !month) {
        return null;
    }

    return new Date(year, month, 0).getDate();
}

/**
 * Return the number of days in a BS month from the injected calendar data.
 *
 * @param {number} bsYear
 * @param {number} bsMonth  1-based
 * @returns {number|null}
 */
function bsDaysInMonth(bsYear, bsMonth) {
    if (!bsYear || !bsMonth) {
        return null;
    }

    const cal = getBsCalendar();
    if (!cal || !cal.monthDays) {
        return null;
    }

    const yearData = cal.monthDays[bsYear];
    if (!yearData) {
        return null;
    }

    return yearData[bsMonth] ?? null;
}

/**
 * Rebuild the day <select> options from 1..maxDays, preserving the
 * current selection (clamped to maxDays). Keeps a blank first option.
 *
 * @param {HTMLSelectElement} daySelect
 * @param {number|null} maxDays
 */
function rebuildDayOptions(daySelect, maxDays) {
    if (!(daySelect instanceof HTMLSelectElement) || !maxDays) {
        return;
    }

    const current = parseInt(daySelect.value, 10) || 0;
    const clamped = current > maxDays ? maxDays : current;

    // Preserve the blank placeholder option.
    const blank = document.createElement('option');
    blank.value = '';
    blank.textContent = 'DD';

    daySelect.innerHTML = '';
    daySelect.appendChild(blank);

    for (let d = 1; d <= maxDays; d++) {
        const opt = document.createElement('option');
        opt.value = String(d);
        opt.textContent = String(d);
        if (d === clamped) {
            opt.selected = true;
        }
        daySelect.appendChild(opt);
    }
}

/**
 * Build a canonical 'YYYY-MM-DD' string from three integer parts.
 * Returns '' if any part is falsy.
 *
 * @param {number} y
 * @param {number} m
 * @param {number} d
 * @returns {string}
 */
function toCanonical(y, m, d) {
    if (!y || !m || !d) {
        return '';
    }

    return `${String(y).padStart(4, '0')}-${String(m).padStart(2, '0')}-${String(d).padStart(2, '0')}`;
}

/**
 * Sync the hidden [date] canonical input from the current AD selects.
 *
 * @param {HTMLSelectElement} ySelect
 * @param {HTMLSelectElement} mSelect
 * @param {HTMLSelectElement} dSelect
 * @param {HTMLInputElement}  canonical
 */
function syncAdCanonical(ySelect, mSelect, dSelect, canonical) {
    const y = parseInt(ySelect.value, 10) || 0;
    const m = parseInt(mSelect.value, 10) || 0;
    const d = parseInt(dSelect.value, 10) || 0;
    canonical.value = toCanonical(y, m, d);
}

/**
 * Wire up one composite-date widget rooted at `root`.
 *
 * @param {HTMLElement} root  Element with [data-composite-date].
 */
function initWidget(root) {
    if (root.__cdInit) {
        return; // already bound
    }
    root.__cdInit = true;

    // ── Shared elements ──────────────────────────────────────────────────────

    const calInput = root.querySelector('[data-cd-calendar]');

    // ── AD elements ──────────────────────────────────────────────────────────

    const adGroup     = root.querySelector('[data-cd-ad-group]');
    const adYSelect   = root.querySelector('[data-cd-ad-y]');
    const adMSelect   = root.querySelector('[data-cd-ad-m]');
    const adDSelect   = root.querySelector('[data-cd-ad-d]');
    const adCanonical = root.querySelector('[data-cd-ad-canonical]');

    // ── BS elements ──────────────────────────────────────────────────────────

    const bsGroup   = root.querySelector('[data-cd-bs-group]');
    const bsYSelect = root.querySelector('[data-cd-bs-y]');
    const bsMSelect = root.querySelector('[data-cd-bs-m]');
    const bsDSelect = root.querySelector('[data-cd-bs-d]');

    // ── Toggle buttons ───────────────────────────────────────────────────────

    const toggleBtns = root.querySelectorAll('[data-cd-toggle-btn]');

    // ── AD day-pruning ───────────────────────────────────────────────────────

    if (adYSelect && adMSelect && adDSelect && adCanonical) {
        const onAdChange = () => {
            const y = parseInt(adYSelect.value, 10) || 0;
            const m = parseInt(adMSelect.value, 10) || 0;
            const max = adDaysInMonth(y, m);

            if (max !== null) {
                rebuildDayOptions(adDSelect, max);
            }

            syncAdCanonical(adYSelect, adMSelect, adDSelect, adCanonical);
        };

        adYSelect.addEventListener('change', onAdChange);
        adMSelect.addEventListener('change', onAdChange);
        adDSelect.addEventListener('change', () => {
            syncAdCanonical(adYSelect, adMSelect, adDSelect, adCanonical);
        });

        // Run immediately so the day list matches any server-side prefill.
        onAdChange();
    }

    // ── BS day-pruning ───────────────────────────────────────────────────────

    if (bsYSelect && bsMSelect && bsDSelect) {
        const onBsChange = () => {
            const y = parseInt(bsYSelect.value, 10) || 0;
            const m = parseInt(bsMSelect.value, 10) || 0;
            const max = bsDaysInMonth(y, m);

            if (max !== null) {
                rebuildDayOptions(bsDSelect, max);
            }
        };

        bsYSelect.addEventListener('change', onBsChange);
        bsMSelect.addEventListener('change', onBsChange);

        // Run immediately for prefilled BS dates.
        onBsChange();
    }

    // ── Toggle switch ────────────────────────────────────────────────────────

    if (toggleBtns.length > 0 && calInput) {
        const activeCls   = ['border-brand-primary', 'bg-brand-primary', 'text-white'];
        const inactiveCls = ['border-border', 'bg-surface', 'text-text'];
        const hoverCls    = ['hover:border-brand-primary', 'hover:text-brand-primary'];

        const applyToggleStyle = (btn, active) => {
            if (active) {
                btn.classList.add(...activeCls);
                btn.classList.remove(...inactiveCls, ...hoverCls);
            } else {
                btn.classList.remove(...activeCls);
                btn.classList.add(...inactiveCls, ...hoverCls);
            }
        };

        const switchCalendar = (calendar) => {
            if (!calInput) {
                return;
            }

            calInput.value = calendar;

            // Show/hide groups
            if (adGroup) {
                adGroup.style.display = calendar === 'ad' ? '' : 'none';
            }
            if (bsGroup) {
                bsGroup.style.display = calendar === 'bs' ? '' : 'none';
            }

            // Update button styles
            toggleBtns.forEach((btn) => {
                applyToggleStyle(btn, btn.getAttribute('data-cd-toggle-btn') === calendar);
            });
        };

        toggleBtns.forEach((btn) => {
            btn.addEventListener('click', (e) => {
                e.preventDefault();
                const cal = btn.getAttribute('data-cd-toggle-btn');
                if (cal) {
                    switchCalendar(cal);
                }
            });
        });
    }
}

/**
 * Scan the document for all composite-date widgets and initialise each.
 * Safe to call multiple times (idempotent via __cdInit flag).
 */
function initCompositeDates() {
    document.querySelectorAll('[data-composite-date]').forEach((root) => {
        if (root instanceof HTMLElement) {
            initWidget(root);
        }
    });
}

// Self-initialise on DOMContentLoaded (public forms load order).
document.addEventListener('DOMContentLoaded', initCompositeDates);

// Re-run after Livewire morphs (admin panel).
document.addEventListener('livewire:update', initCompositeDates);
