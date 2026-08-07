/**
 * Admin form auto-save to localStorage (v3).
 *
 * Activation: presence of [data-autosave-root] on the page (added to <main>
 * in dashboard.blade.php). Does nothing if the attribute is absent.
 *
 * ---------------------------------------------------------------------------
 * Storage
 * ---------------------------------------------------------------------------
 * Key:   `fewaoms:autosave:v3:<encodeURIComponent(scope)>:<locationKey>`
 * Value: { savedAt: <ms>, scope: <string>, fields: { [storeKey]: {kind, value} } }
 *
 * `scope` comes from `data-autosave-scope` on the root (emitted by the layout as
 * "t<tenant-id>:a<admin-id>" / "t<tenant-id>:u<user-id>"), defaulting to "anon".
 * WHY: before v2 the key was pathname-only, so two admins sharing one browser on
 * the same tenant host were offered each other's drafts.
 *
 * `locationKey` is `pathname` PLUS a canonicalised `location.search` (see
 * normalizedSearch). WHY: several admin screens change WHICH RECORDS are on
 * screen purely through `#[Url]` query state while the path stays put —
 * Admin/I18n/TerminologyManager binds `#[Url(as:'group')] $group` and
 * `#[Url(as:'q')] $search` (TerminologyManager.php:31-35) and then indexes its
 * inputs BY ROW POSITION (`wire:model="values.{i}.{locale}"`,
 * terminology-manager.blade.php:54). Under a path-only key, `values.0.en` typed
 * for group A was a candidate for restore into group B's row 0 — a different
 * translation key entirely. That is a wrong WRITE, not a UX nit.
 *
 * Each version bump deliberately ORPHANS every pre-existing entry rather than
 * risk misreading it under new semantics; the orphans are then pruned by
 * gcSweep's legacy branch on the next page load. v1→v2 did this because a v1
 * draft's author is unknowable; v2→v3 does it because a v2 storeKey lacks the
 * record discriminator below, so a v2 entry read on a v3 page would report its
 * fields as permanently "out of reach" and put a phantom skipped-count on the
 * banner for the rest of the TTL. In-flight drafts are discarded at deploy,
 * which is the intended trade.
 *
 * Entries belonging to ANOTHER scope are never read and never offered, but they
 * are also never deleted on a routine page load (see gcSweep).
 *
 * ---------------------------------------------------------------------------
 * Field identity (`storeKey`)
 * ---------------------------------------------------------------------------
 *   `<componentScope>|<kind>:<fieldKey>`
 *
 *   componentScope — the chain of Livewire component NAMES (from `wire:snapshot`
 *                    memo.name, which is stable across reloads unlike `wire:id`)
 *                    from the outermost to the nearest ancestor, plus an ordinal
 *                    when several instances of one component are on the page,
 *                    plus a RECORD DISCRIMINATOR (see recordDiscriminator).
 *                    Without this, a nested child (e.g. <x-admin.combobox>, whose
 *                    props are literally `search` / `newLabel`) collides with the
 *                    parent form's own keys.
 *   kind           — scalar | bool | radio | checkboxgroup | multiselect | trix
 *   fieldKey       — wire:model (any modifier, stripped) → name → id
 *
 * ---------------------------------------------------------------------------
 * Record identity (the inline-edit-form collision)
 * ---------------------------------------------------------------------------
 * ~24 admin components edit different ROWS through a form that is revealed in
 * place, without the URL ever changing (Associates/AssociateTable,
 * Medicines/DefinitionTable, EmergencyContacts/Index, Mailbox/MailboxContacts,
 * Loans/Settings/*, the Accounting CategoryManager, …). Path + component name
 * alone are identical for row A and row B, so a draft typed for A was a
 * candidate for restore into B.
 *
 * Every one of those forms is opened by a Livewire ACTION (`wire:click="edit(5)"`
 * — there is no Alpine-only edit form in this codebase), so by the time the
 * fields exist in the DOM the component's `wire:snapshot` already carries the id
 * of the record being edited. recordDiscriminator lifts it out of
 * `snapshot.data` and folds it into the storeKey, so A's draft and B's draft are
 * simply different keys: B's form never sees A's text, and A's draft survives
 * intact instead of being clobbered.
 *
 * When no id is present (create mode) no discriminator is emitted, so an "Add"
 * form keeps exactly the v2 behaviour. Note that create mode is NOT always
 * `null`: Medicines/DefinitionTable sets `$editingId = 0` (DefinitionTable.php:149),
 * so 0/''/false are all treated as "no record".
 *
 * This is deliberately conservative — an id we cannot read means we emit NO
 * discriminator and fall back to the old (path+component) key rather than
 * inventing one. Combined with the empty-only rule for late-appearing fields
 * (below), the failure mode is a draft that is not offered, never a draft
 * written onto the wrong row.
 *
 * KNOWN RESIDUAL GAP: Admin/I18n/TerminologyManager also slices its rows with
 * `public int $page` (TerminologyManager.php:37), which is NOT `#[Url]`-bound, so
 * paging does not change `location.search`. It IS covered by the snapshot
 * discriminator (`page` is read from snapshot.data), but a component that slices
 * rows through some other bespoke, non-id property would still collide. The
 * permanent fix for those is a `data-skip-autosave` (or an explicit record hook)
 * in the Blade, not more guessing here.
 *
 * ---------------------------------------------------------------------------
 * Rich text (Trix)
 * ---------------------------------------------------------------------------
 * <trix-editor> lives inside `wire:ignore` and is mirrored into a paired hidden
 * <input> (see resources/views/components/superadmin/trix-editor.blade.php). v1
 * skipped both, which is why the Forms builder — whose bilingual description
 * editors are Trix — captured essentially nothing. We persist the hidden input's
 * HTML string under a
 * `trix` kind, and restore by writing the input, calling `editor.loadHTML()` and
 * dispatching `trix-change` so the component's Alpine wrapper pushes the value
 * into the entangled Livewire property.
 *
 * ---------------------------------------------------------------------------
 * Safety rules that make the banner trustworthy
 * ---------------------------------------------------------------------------
 * 1. MERGE, never replace, on capture — a capture taken while a modal/tab is open
 *    must not wipe the fields that are currently out of the DOM.
 * 2. Restore ONLY fields that exist in the CURRENT DOM and actually differ. The
 *    banner reports that count and is never shown when the count is 0, so a
 *    Restore click can never be a no-op.
 * 3. Indexed/repeater keys (`field.options_json.0.value`) are position-dependent.
 *    A whole indexed group is restored only when the stored index set EXACTLY
 *    matches the DOM's AND every DOM cell in the group is empty; otherwise every
 *    row in that group is skipped. Writing row 0's value into row 1 is data
 *    corruption, so "skip" always wins. Capture REBUILDS (not merges) any indexed
 *    group that is on screen, so deleting a row cannot strand the draft.
 * 4. Confidential fields are never persisted (see CONFIDENTIAL_* below), and
 *    `data-skip-autosave` on the field or any ancestor opts anything out.
 * 5. `search`/`q`/`page`/`perPage` are never captured. `status`, `filter*`,
 *    `sort`/`sortBy`/`sortDir` and friends are skipped ONLY in a list context —
 *    they are real edit fields on several admin forms, and dropping them made
 *    Restore silently revert a status the admin had just changed.
 * 6. A TTL/legacy GC sweep runs on init so a full localStorage quota can't
 *    silently kill autosave everywhere. It never touches another identity's
 *    drafts — only the quota-retry path does that.
 * 7. The banner is RE-PLANNED whenever the DOM gains nodes, so fields behind a
 *    closed modal or an inactive tab become restorable the moment they appear.
 *    Late-appearing fields are only offered into EMPTY inputs.
 *
 * Known gaps (documented, not yet built):
 *   - Tenant-authored dynamic field keys (`custom_fields.{key}`) cannot be judged
 *     by an English denylist. The right fix is a per-field-definition
 *     "confidential" flag rendering `data-skip-autosave`, which nothing emits yet.
 *   - The capture debounce is module-global: a field cleared immediately before a
 *     Livewire DOM swap can be re-captured from the pre-swap DOM.
 *
 * Clear-on-save: uses `Livewire.hook('commit', ...)`. The draft is cleared ONLY
 * when a commit (with >=1 action call) succeeds with an empty `memo.errors` AND
 * produces an `effects.redirect`. A redirect is the reliable "the whole form was
 * saved" signal — full-form saves redirect, while inline sub-actions
 * (updateEmail, saveItem, saveRow, …) succeed in place and must NOT clear the
 * page draft (that was bug B4). The clear survives the redirect via a
 * sessionStorage pending-clear flag, consumed on the destination page's init().
 *
 * Livewire v3.8.0 hook shape (verified from dist/livewire.esm.js line 8642):
 *   Livewire.hook('commit', ({ component, commit, succeed, fail, respond }) => { ... })
 *
 * ---------------------------------------------------------------------------
 * Save FAILURE signalling
 * ---------------------------------------------------------------------------
 * A save that 419s on an expired session (a known bug class in this app) or 500s
 * server-side used to be indistinguishable from "not saved yet": the draft was
 * correctly KEPT, but nothing on screen said so, so the admin could reasonably
 * close the tab believing their work had landed.
 *
 * On failure we now (a) flush the 400ms capture debounce immediately — the
 * keystroke that triggered the save may still be sitting in the pending timer,
 * and a failed save is precisely when the draft matters most — and (b) render a
 * `[data-autosave-error]` notice that names the failure and, only when a draft
 * genuinely exists, says the work is still in this browser.
 *
 * The notice is hung off the REQUEST hook, not the commit hook. Verified from
 * dist/livewire.esm.js: the commit-level `fail` is invoked as `fail()` with NO
 * arguments (line 7954), so a commit-hook handler cannot tell 419 from 500. The
 * request-level `fail` is the only one carrying `{ status, content,
 * preventDefault }` — line 8130 for a network error (status 503) and line 8149
 * for a non-2xx response. We never call `preventDefault`: Livewire's own
 * page-expiry handling and failure modal must keep working exactly as before.
 *
 * Validation errors are NOT failures — they come back 200 with the messages in
 * the snapshot — so this never cries wolf on an invalid form.
 */

// ---------------------------------------------------------------------------
// Constants
// ---------------------------------------------------------------------------

const STORAGE_ROOT = 'fewaoms:autosave:';
const STORAGE_VERSION = 'v3';
const STORAGE_PREFIX = STORAGE_ROOT + STORAGE_VERSION + ':';

// Pending-clear key (sessionStorage). On a successful save we record WHICH
// scope+path draft should be cleared, then consume it on the next page view.
// sessionStorage (not an in-memory var) is required because a Livewire
// `effects.redirect` does a FULL-PAGE navigation that destroys all JS state and
// never fires `livewire:navigated`. (BUG 2)
const PENDING_CLEAR_KEY = 'fewaoms:autosave:pendingClear:v1';

const MAX_AGE_MS = 24 * 60 * 60 * 1000; // 24 hours
const DEBOUNCE_MS = 400;

const EXCLUDED_TYPES = new Set([
    'password', 'file', 'hidden', 'submit', 'button', 'reset', 'image', 'range', 'color',
]);

/**
 * Confidential-field policy (owner requirement: "no need to store confidential
 * information … no need to store PII fields in browser, just forms data like
 * name, phone number etc").
 *
 * Matching is done on a SQUASHED form of the key (lowercased, every non
 * alphanumeric character removed) so `document_number`, `documentNumber` and
 * `document-number` are all one needle.
 */
const CONFIDENTIAL_SUBSTRINGS = [
    'citizenship', 'passport', 'password', 'passwd',
    'apikey', 'accesstoken', 'refreshtoken', 'bearertoken', 'clientsecret', 'privatekey',
    'nationalid', 'documentnumber', 'idnumber', 'registrationnumber',
    // License/licence in both spellings and both "number"/"no" suffixes — the
    // pharmacy DDA form binds `ddaLicenseNo`, which `licensenumber` alone missed.
    'licensenumber', 'licenseno', 'licencenumber', 'licenceno', 'licence',
    'cardnumber', 'creditcard', 'debitcard', 'accountnumber', 'bankaccount',
    'securitycode', 'onetimecode', 'otpcode', 'verificationcode',
    'pannumber', 'vatnumber', 'taxid', 'taxnumber',
    // Belt-and-braces layer for integration/credential settings. The Blade side
    // marks known secret inputs with `data-skip-autosave`, but that only covers
    // the fields someone remembered; these needles survive a NEW settings field
    // being added later by someone who never heard of this module.
    'credential', 'webhook',
    'accesskey', 'signingkey', 'encryptionkey', 'sharedkey',
    // Request-signing material. NOT a bare 'signature' substring: the
    // certificate designer binds `templateForm.footer.signatures.*.label_ne`
    // (certificate-designer-form.blade.php:226-240), which is a visible label
    // like "Chairperson" and must keep autosaving. The plural collection there
    // tokenises to `signatures`, so the singular TOKEN below leaves it alone.
    'signaturekey', 'signaturesecret', 'webhooksignature', 'hmacsignature',
];

/**
 * Exact key-SEGMENT matches. Used for short needles where a substring test would
 * over-match (`pan` in "japan"/"panel", `card` in "cardio"). The key is split on
 * non-alphanumerics AND camelCase boundaries first.
 *
 * NOTE the deliberate over-exclusion: `card` also matches the ID-card designer's
 * `card*` bindings. Losing autosave on a template designer is strictly safer than
 * persisting a payment card, and `data-skip-autosave` is not needed to make it so.
 */
const CONFIDENTIAL_TOKENS = new Set([
    'pan', 'otp', 'cvv', 'cvc', 'ssn', 'nid', 'iban', 'pin', 'card',
    'token', 'tokens', 'secret', 'secrets', 'password', 'citizenship', 'apikey',
    // `salt` must be a token, never a substring — squash('assault_count') would
    // contain "salt". As a key SEGMENT it only ever means password salt.
    'salt',
    // Singular only. `signature`/`hmac` name request-signing material;
    // `signatures` (the certificate designer's footer label collection) does not
    // match, which is the whole point of tokenising instead of substring-matching.
    'signature', 'hmac',
]);

/**
 * Deliberate over-exclusion, restated because it looks like a bug in review:
 * these needles also swallow harmless neighbours — `token_help_text` (a label),
 * `password_policy_days` (a number), and every `card*` binding in the ID-card
 * designer. That is the intended trade. A dropped draft on a help-text field
 * costs an admin one retype; a persisted credential is a security incident, and
 * this layer exists precisely for the fields nobody remembered to mark. No
 * allowlist is carved out here, because every hole punched through a
 * credential guard is a hole someone will eventually fall through.
 */

/** Browser autocomplete hints that mark a field as payment/credential material. */
const CONFIDENTIAL_AUTOCOMPLETE = new Set([
    'cc-number', 'cc-csc', 'cc-exp', 'cc-exp-month', 'cc-exp-year', 'cc-name',
    'one-time-code', 'current-password', 'new-password',
]);

/**
 * Filter / pagination bindings that are NEVER a real edit field at the top level,
 * whatever page they appear on. Matched against the FIRST dotted segment only, so
 * `meta.search_terms` or `form.page_title` are untouched.
 */
const FILTER_SEGMENTS_ALWAYS = [
    /^search$/i, /^q$/i, /^page$/i, /^perpage$/i, /^per_page$/i,
];

/**
 * Bindings that are filters ON A LIST PAGE but genuine edit fields elsewhere.
 *
 * `status` is a real binding on saving-scheme-form, sub-org-form, ticket-detail,
 * availability-network-form, document-review, request-detail and
 * payment-method-table; `sortOrder` is a real numeric field on
 * legal-category-form and notification-rule-manager. Blocking these outright made
 * Restore silently revert a status the admin had just changed — worse than not
 * restoring at all. They are therefore only skipped in a list context (see
 * isListContext).
 *
 * NOTE the deliberately narrow sort pattern: `sort`, `sortBy`, `sortDir`,
 * `sortField` are table state; `sortOrder` is a form field and must NOT match.
 */
const FILTER_SEGMENTS_LIST_ONLY = [
    /^filter/i, /^status$/i, /^sort(by|dir|field)?$/i, /^direction$/i, /^order_?by$/i, /^tab$/i,
];

/** Transient props of nested Livewire children (combobox search boxes, etc.). */
const NESTED_TRANSIENT_SEGMENTS = [
    /^search$/i, /^newlabel$/i, /^query$/i, /^term$/i, /^keyword$/i,
];

const DEFAULT_I18N = {
    message: 'You have unsaved changes from a previous session (:count field(s) can be restored).',
    restore: 'Restore',
    discard: 'Discard',
    attachments: 'Uploaded files and images are not saved and must be re-attached.',
    skipped: ':count more saved field(s) are not on screen right now — open the tab, panel or dialog they belong to.',
    // Save-failure notice. dashboard.blade.php emits all five as
    // data-autosave-i18n-* attributes (enforced by AutosaveTranslationWiringTest);
    // these remain the fallback for any host that does not.
    //
    // "Nothing was saved", NOT "nothing was sent": this branch is reached only
    // when the request DID reach the server (419 routes to sessionExpired and
    // 503/0 to offline), so a 500 after a partial write would make "not sent" a
    // lie about the one case that uses this string.
    saveFailed: 'Your changes could NOT be saved (error :status). Nothing was saved.',
    sessionExpired: 'Your session expired, so your changes were NOT saved. Sign in again in another tab, then save.',
    offline: 'The server could not be reached, so your changes were NOT saved. Check your connection and try again.',
    draftKept: 'Your typing is still stored in this browser — it will be offered for restore if you reload.',
    dismiss: 'Dismiss',
};

// Scheduled-banner timeout id, so overlapping init/reinit events collapse into a
// single trailing banner evaluation instead of inserting two banners. (BUG 1)
let _bannerTimer = null;
let _saveTimer = null;

// ---------------------------------------------------------------------------
// Scope + storage helpers
// ---------------------------------------------------------------------------

/** Identity the drafts on this page belong to. Never empty. */
function scopeOf(root) {
    const raw = (root && typeof root.getAttribute === 'function')
        ? (root.getAttribute('data-autosave-scope') || '')
        : '';
    const trimmed = String(raw).trim();
    return trimmed || 'anon';
}

/**
 * Canonical signature of the query string.
 *
 * Query state decides WHICH RECORDS a page shows without the path ever changing
 * (Livewire `#[Url]` filters, tabs and pagination), so it has to be part of the
 * page identity — but the raw string is too noisy to use directly:
 *
 *   - `#[Url]` writes params through history.pushState in whatever order the
 *     properties happen to update, so `?group=auth&q=x` and `?q=x&group=auth`
 *     are the same view. Sorting makes the key stable.
 *   - Livewire DROPS a param once it returns to its initial value, so `?group=`
 *     and no `group` at all mean the same view. Empty values are therefore
 *     discarded rather than keyed separately, which stops a draft becoming
 *     unreachable just because a filter was cleared.
 *
 * Everything else is kept, including `q`/`page`: those genuinely change which
 * rows are on screen, and on a position-indexed grid (`values.0.en`) that means
 * they change what row 0 IS.
 */
function normalizedSearch(search) {
    let raw = search;
    if (raw == null) {
        raw = (typeof window !== 'undefined' && window.location) ? window.location.search : '';
    }
    const str = String(raw || '');
    if (!str || str === '?') return '';
    try {
        const pairs = [];
        new URLSearchParams(str).forEach((value, key) => {
            if (value === '') return;
            pairs.push([key, value]);
        });
        if (!pairs.length) return '';
        pairs.sort((a, b) => (a[0] === b[0]
            ? (a[1] < b[1] ? -1 : (a[1] > b[1] ? 1 : 0))
            : (a[0] < b[0] ? -1 : 1)));
        return pairs
            .map(([k, v]) => encodeURIComponent(k) + '=' + encodeURIComponent(v))
            .join('&');
    } catch (_) {
        return '';
    }
}

/**
 * Which PAGE VIEW a draft belongs to: pathname plus the canonical query.
 *
 * Resolved fresh on every call rather than captured once, because Livewire
 * rewrites the query string in place (no navigation, no reload) whenever an
 * `#[Url]` property changes.
 */
function locationKey() {
    const loc = (typeof window !== 'undefined') ? window.location : null;
    const path = loc ? loc.pathname : '';
    const query = normalizedSearch(loc ? loc.search : '');
    return query ? path + '?' + query : path;
}

function storageKey(scope, pathname) {
    return STORAGE_PREFIX + encodeURIComponent(scope) + ':' + pathname;
}

function readEntry(scope, pathname) {
    try {
        const raw = localStorage.getItem(storageKey(scope, pathname));
        if (!raw) return null;
        const entry = JSON.parse(raw);
        if (!entry || typeof entry.savedAt !== 'number') return null;
        if (Date.now() - entry.savedAt > MAX_AGE_MS) {
            localStorage.removeItem(storageKey(scope, pathname));
            return null;
        }
        // Belt-and-braces: the key already carries the scope, but never hand a
        // draft written by another identity to the current one.
        if (entry.scope && entry.scope !== scope) return null;
        return entry;
    } catch (_) {
        return null;
    }
}

function writeEntry(scope, pathname, fields) {
    const payload = JSON.stringify({ savedAt: Date.now(), scope, fields });
    try {
        localStorage.setItem(storageKey(scope, pathname), payload);
        return true;
    } catch (_) {
        // Quota exhausted (possibly by OTHER apps on this origin). Reclaim what
        // we own and try once more; if it still fails, drop this draft rather
        // than leaving a half-written entry behind.
        //
        // This is the ONLY place other identities' drafts are evicted: here we
        // are otherwise about to lose the draft in hand, so trading a dormant
        // foreign draft for a live one is the right call. gcSweep() must never
        // do it (see its docblock).
        gcSweep(scope);
        evictOtherScopes(scope);
        try {
            localStorage.setItem(storageKey(scope, pathname), payload);
            return true;
        } catch (_) {
            try { localStorage.removeItem(storageKey(scope, pathname)); } catch (_) {}
            return false;
        }
    }
}

function clearEntry(scope, pathname) {
    try {
        localStorage.removeItem(storageKey(scope, pathname));
    } catch (_) {}
}

/**
 * Drop every autosave entry that is expired, unparseable, or from a previous
 * schema version. Returns the number removed.
 *
 * It deliberately does NOT touch entries belonging to another scope. This layout
 * also serves the member portal, and AdminNavBuilder derives $isAdmin from the
 * ROUTE (`request()->routeIs('admin.*')`), not the session — so one person's
 * scope can differ between two open tabs. A cross-scope sweep here would let an
 * admin destroy their own half-finished draft simply by opening /you in another
 * tab. Foreign entries are already unreachable (the key namespaces by scope and
 * readEntry refuses a mismatched one), so deleting them buys nothing.
 */
function gcSweep(currentScope) { // eslint-disable-line no-unused-vars
    let removed = 0;
    try {
        const doomed = [];
        for (let i = 0; i < localStorage.length; i++) {
            const key = localStorage.key(i);
            if (!key || key.indexOf(STORAGE_ROOT) !== 0) continue;
            if (key === PENDING_CLEAR_KEY) continue;
            if (key.indexOf(STORAGE_PREFIX) !== 0) { doomed.push(key); continue; } // legacy v1
            let entry = null;
            try { entry = JSON.parse(localStorage.getItem(key)); } catch (_) {}
            if (!entry || typeof entry.savedAt !== 'number') { doomed.push(key); continue; }
            if (Date.now() - entry.savedAt > MAX_AGE_MS) { doomed.push(key); continue; }
        }
        doomed.forEach((k) => {
            try { localStorage.removeItem(k); removed++; } catch (_) {}
        });
    } catch (_) {}
    return removed;
}

/**
 * Quota-reclaim ONLY: drop entries belonging to other identities.
 *
 * Called from writeEntry's retry path, where the alternative is losing the draft
 * the user is typing right now. Never call it on a plain page load.
 */
function evictOtherScopes(currentScope) {
    let removed = 0;
    if (!currentScope) return removed;
    try {
        const doomed = [];
        for (let i = 0; i < localStorage.length; i++) {
            const key = localStorage.key(i);
            if (!key || key.indexOf(STORAGE_PREFIX) !== 0) continue;
            let entry = null;
            try { entry = JSON.parse(localStorage.getItem(key)); } catch (_) {}
            if (entry && entry.scope && entry.scope !== currentScope) doomed.push(key);
        }
        doomed.forEach((k) => {
            try { localStorage.removeItem(k); removed++; } catch (_) {}
        });
    } catch (_) {}
    return removed;
}

/** Remove every draft belonging to one scope (used on logout). */
function clearScope(scope) {
    let removed = 0;
    try {
        const prefix = STORAGE_PREFIX + encodeURIComponent(scope) + ':';
        const doomed = [];
        for (let i = 0; i < localStorage.length; i++) {
            const key = localStorage.key(i);
            if (key && key.indexOf(prefix) === 0) doomed.push(key);
        }
        doomed.forEach((k) => {
            try { localStorage.removeItem(k); removed++; } catch (_) {}
        });
    } catch (_) {}
    return removed;
}

// ---------------------------------------------------------------------------
// Pending-clear (survives a full-page redirect via sessionStorage). (BUG 2)
// ---------------------------------------------------------------------------

function markPendingClear(scope, pathname) {
    try {
        sessionStorage.setItem(PENDING_CLEAR_KEY, JSON.stringify({ scope, pathname }));
    } catch (_) {}
}

function consumePendingClear() {
    try {
        const raw = sessionStorage.getItem(PENDING_CLEAR_KEY);
        if (!raw) return;
        sessionStorage.removeItem(PENDING_CLEAR_KEY);
        const parsed = JSON.parse(raw);
        if (parsed && parsed.pathname) clearEntry(parsed.scope || 'anon', parsed.pathname);
    } catch (_) {
        try { sessionStorage.removeItem(PENDING_CLEAR_KEY); } catch (_) {}
    }
}

// ---------------------------------------------------------------------------
// Field key extraction + normalisation
// ---------------------------------------------------------------------------

/**
 * Given an element, return its stable field key or null if none.
 * Priority: wire:model (any modifier, stripped) → name → id.
 */
function fieldKey(el) {
    if (!el || !el.attributes) return null;
    for (let i = 0; i < el.attributes.length; i++) {
        const attr = el.attributes[i];
        if (attr.name === 'wire:model' || attr.name.startsWith('wire:model.')) {
            const val = attr.value.trim();
            return val || null;
        }
    }
    if (el.name) return el.name;
    if (el.id) return el.id;
    return null;
}

/** "field.options_json.0.labelEn" → ["field","options","json","0","label","en"] */
function keyTokens(value) {
    return String(value || '')
        .replace(/([a-z0-9])([A-Z])/g, '$1 $2')
        .toLowerCase()
        .split(/[^a-z0-9]+/)
        .filter(Boolean);
}

function squash(value) {
    return String(value || '').toLowerCase().replace(/[^a-z0-9]+/g, '');
}

function firstSegment(key) {
    return String(key || '').split('.')[0];
}

// ---------------------------------------------------------------------------
// Exclusion checks
// ---------------------------------------------------------------------------

function isSidebarSearch(el) {
    return !!(el.closest && el.closest('#dashboard-nav'));
}

/**
 * Trix DOM. The <trix-editor> itself and its paired hidden input are handled by
 * the dedicated `trix` kind, not by the generic input walker.
 */
function isTrixRelated(el) {
    if (el.tagName && el.tagName.toLowerCase() === 'trix-editor') return true;
    if ((el.type || '').toLowerCase() === 'hidden') {
        const parent = el.parentElement;
        if (parent && parent.querySelector && parent.querySelector('trix-editor')) return true;
    }
    return false;
}

/** True when the key names something we must never write to localStorage. */
function isConfidentialKey(key) {
    if (!key) return false;
    const flat = squash(key);
    if (!flat) return false;
    for (let i = 0; i < CONFIDENTIAL_SUBSTRINGS.length; i++) {
        if (flat.indexOf(CONFIDENTIAL_SUBSTRINGS[i]) !== -1) return true;
    }
    const tokens = keyTokens(key);
    for (let i = 0; i < tokens.length; i++) {
        if (CONFIDENTIAL_TOKENS.has(tokens[i])) return true;
    }
    return false;
}

function isConfidentialElement(el) {
    if (!el) return false;
    const auto = (el.getAttribute && el.getAttribute('autocomplete')) || '';
    if (auto && CONFIDENTIAL_AUTOCOMPLETE.has(auto.trim().toLowerCase())) return true;
    if (isConfidentialKey(fieldKey(el))) return true;
    if (isConfidentialKey(el.name)) return true;
    if (isConfidentialKey(el.id)) return true;
    return false;
}

/**
 * Is this element part of a list/table UI rather than an edit form?
 *
 * Two independent signals, either is enough:
 *   1. the nearest Livewire component is named like a listing
 *      (admin.forms.forms-table, *-list, *-index, …);
 *   2. the binding is `wire:model.live*` AND the element is not inside a <form>
 *      — a live-updating control outside a form is a filter, not a field.
 */
function isListContext(el) {
    const chain = componentChain(el);
    if (chain.length) {
        // componentBaseName, NOT componentIdentity: the identity now carries a
        // trailing record discriminator (`…@editingId=5`) and this test is
        // `$`-anchored, so matching against the full identity would silently
        // stop recognising a table the moment its inline edit form was opened.
        const name = componentBaseName(chain[chain.length - 1]);
        if (/(^|[.\-_])(table|list|index|browser|picker)(#\d+)?$/i.test(name)) return true;
    }
    if (el.closest && el.closest('form')) return false;
    if (!el.attributes) return false;
    for (let i = 0; i < el.attributes.length; i++) {
        const n = el.attributes[i].name;
        if (n === 'wire:model.live' || n.startsWith('wire:model.live.')) return true;
    }
    return false;
}

/**
 * Filter/pagination bindings — the source of phantom banners on read-only tables.
 * Context-sensitive: see FILTER_SEGMENTS_LIST_ONLY for why `status` and friends
 * are only skipped on listing pages.
 */
function isFilterKey(key, el) {
    const seg = firstSegment(key);
    if (!seg) return false;
    if (FILTER_SEGMENTS_ALWAYS.some((re) => re.test(seg))) return true;
    if (!FILTER_SEGMENTS_LIST_ONLY.some((re) => re.test(seg))) return false;
    // Without an element we cannot judge context; err towards KEEPING the field,
    // because dropping a real `status` silently reverts it on Restore.
    return el ? isListContext(el) : false;
}

function isNestedTransientKey(key) {
    const seg = firstSegment(key);
    if (!seg) return false;
    return NESTED_TRANSIENT_SEGMENTS.some((re) => re.test(seg));
}

function isExcluded(el, root) {
    if (!el) return true;
    if (EXCLUDED_TYPES.has((el.type || '').toLowerCase())) return true;
    // Explicit opt-out (self or ancestor)
    if (el.closest && el.closest('[data-skip-autosave]')) return true;
    if (isSidebarSearch(el)) return true;
    if (isTrixRelated(el)) return true;
    // <x-admin.combobox> is a nested Livewire child whose only inputs are the
    // transient `search` / `newLabel` props. Never worth persisting; restoring
    // them would repopulate a search box with junk.
    if (el.closest && el.closest('[data-combobox]')) return true;

    const key = fieldKey(el);
    if (!key) return true;
    if (isFilterKey(key, el)) return true;
    if (isConfidentialElement(el)) return true;
    if (componentChain(el).length > 1 && isNestedTransientKey(key)) return true;

    return false;
}

// ---------------------------------------------------------------------------
// Per-pass memo. buildDomMap walks every input once; grouped kinds would
// otherwise re-scan the whole root per member element. Only live for the
// duration of one pass, because group membership — and, since v3, the record a
// component is editing — changes as the DOM changes. Anything cached here is
// therefore thrown away the moment the pass ends, which is what makes it safe
// to cache snapshot-derived state at all.
//
// Declared ahead of the component-scoping helpers that read it: they only touch
// it at call time, but a `let` used above its declaration is a temporal-dead-zone
// trap waiting for the next refactor.
// ---------------------------------------------------------------------------

let _passCache = null;      // groupMembers, keyed by a descriptor string
let _passIdentity = null;   // Map<component root node, identity string>
let _passScope = null;      // Map<element, component-scope string>
let _passRoots = null;      // the document's [wire:id] nodes, resolved once

function runInPass(fn) {
    const owned = _passCache === null;
    if (owned) {
        _passCache = new Map();
        _passIdentity = new Map();
        _passScope = new Map();
        _passRoots = null;
    }
    try {
        return fn();
    } finally {
        if (owned) {
            _passCache = null;
            _passIdentity = null;
            _passScope = null;
            _passRoots = null;
        }
    }
}

// ---------------------------------------------------------------------------
// Livewire component scoping
//
// `wire:id` is regenerated on every request, so it can NOT be part of a storage
// key. `wire:snapshot` carries `memo.name` — the component alias, e.g.
// "admin.forms.form-builder" — which IS stable across reloads.
// ---------------------------------------------------------------------------

function componentChain(el) {
    const chain = [];
    let node = (el && el.closest) ? el.closest('[wire\\:id]') : null;
    let guard = 0;
    while (node && guard++ < 32) {
        chain.unshift(node);
        node = node.parentElement ? node.parentElement.closest('[wire\\:id]') : null;
    }
    return chain;
}

function parseSnapshot(node) {
    const snap = (node && node.getAttribute) ? node.getAttribute('wire:snapshot') : null;
    if (!snap) return null;
    try {
        return JSON.parse(snap);
    } catch (_) {
        return null;
    }
}

/**
 * Public props that identify WHICH RECORD a component is editing.
 *
 * Derived from the codebase rather than guessed: `editingId` is used by 24
 * admin components, with `editingContactId` (Mailbox/MailboxContacts.php:20),
 * `editingFieldId` (Forms/FormBuilder.php:89), `editingTypeId` /
 * `editingProjectId` (Projects/ProjectsPage.php:21,32),
 * `selectedMemberTypeId` (Membership/MembershipPage.php:22) and
 * `selectedCampaignId` (Fundraiser/FundraiserReportsPage.php:17) making up the
 * tail. The pattern generalises over all of them so a component added next
 * month is covered without touching this file.
 *
 * `creatingType` (Accounting/CategoryManager.php:27) is matched by the `Type`
 * arm: it is the companion flag that says WHICH KIND of record is being
 * created while `editingId` is null, so two different "new category" forms do
 * not share one draft.
 *
 * `confirmDeleteId` is deliberately NOT matched. It is a delete-confirmation
 * modal, not an edit target; folding it in would change the key of every field
 * on the page the instant a delete dialog opened, stranding the real draft.
 */
const RECORD_PROP_RE = /^(editing|selected|creating)[A-Za-z]*(Id|Type)$/;

/**
 * Props that slice WHICH ENTITY a shared set of edit fields refers to.
 *
 * Settings/LocationSettings is the case that forces this: one `editingId` +
 * `editingNameEn`/`editingNameNe` pair is reused across FOUR tabs
 * (LocationSettings.php:19,47-49), so province #3 and district #3 produce an
 * identical `editingId=3` key. Without the tab, a province's Nepali name is
 * offered onto a district. `$activeTab` is a plain property, not `#[Url]`, so
 * the query-string half of the key cannot see it either.
 */
const SLICE_PROP_RE = /^(active|current|selected)?(tab|subtab)$/i;

/**
 * Props whose value is a RECORD ARRAY carrying its own `id`.
 *
 * Availability/AvailabilityFieldsPage is the one page in the audit with a
 * genuine wholesale-overwrite path and NO id-shaped property: its record id
 * lives at `$form['id']` (AvailabilityFieldsPage.php:22-32, set by edit() at
 * :61-77). Its form is also completely ungated by any `@if`, so it is present
 * at first plan, so `lateKeySet` returns null, so `emptyOnly` never engages —
 * this discriminator is the only thing standing between "edit field A, abandon,
 * reload, open field B" and B being overwritten with A's content on save.
 */
const RECORD_ARRAY_PROP_RE = /^(form|record|model|item|row)$/i;

/**
 * Livewire wraps non-scalar property values as `[value, {s: 'arr'}]` tuples in
 * the snapshot. Unwrap one level so a plain array/object can be inspected.
 */
function unwrapLivewireValue(value) {
    if (Array.isArray(value)
        && value.length === 2
        && value[1]
        && typeof value[1] === 'object'
        && !Array.isArray(value[1])
        && typeof value[1].s === 'string') {
        return value[0];
    }
    return value;
}

/** Only primitives can be an id; Livewire tuple-serialises anything richer. */
function discriminatorValue(value) {
    if (value === null || value === undefined) return null;
    const type = typeof value;
    if (type === 'number') return Number.isFinite(value) ? String(value) : null;
    if (type === 'string') return value;
    if (type === 'boolean') return value ? '1' : '0';
    return null;
}

/** `|` and `:` are storeKey separators and `,`/`@` are ours — never leak them. */
function sanitiseDiscriminator(value) {
    return String(value).replace(/[^A-Za-z0-9_.-]+/g, '_').slice(0, 64);
}

/**
 * The `@name=value,…` suffix that pins a component's identity to the record it
 * is currently editing. Empty string when there is nothing to pin to.
 *
 * Keys are sorted so PHP's property order can never reorder the result, and a
 * FALSY id means "not editing anything" — create mode emits no suffix at all,
 * which keeps "Add" forms behaving exactly as they did before. 0 counts as
 * falsy on purpose: Medicines/DefinitionTable.php:149 uses `$editingId = 0` for
 * its add form, not null, so a null-only test would silently mis-key it.
 *
 * `page` is folded in whenever it is numeric. It is the one non-id property that
 * changes which records the rendered rows ARE (Admin/I18n/TerminologyManager
 * indexes inputs by row position and pages 50 at a time without touching the
 * URL). Restricting it to numbers keeps a hypothetical string field called
 * `page` out, and the module already treats `page` as pagination-only
 * everywhere else — FILTER_SEGMENTS_ALWAYS refuses to capture it as a field.
 */
function recordDiscriminator(data) {
    if (!data || typeof data !== 'object' || Array.isArray(data)) return '';

    const parts = [];
    Object.keys(data).sort().forEach((name) => {
        const raw = data[name];

        // A record array (`form: [{id: 5, …}, {s:'arr'}]`) — pin to its id.
        if (RECORD_ARRAY_PROP_RE.test(name)) {
            const unwrapped = unwrapLivewireValue(raw);
            if (unwrapped && typeof unwrapped === 'object' && !Array.isArray(unwrapped)) {
                const nested = discriminatorValue(unwrapLivewireValue(unwrapped.id));
                if (nested !== null && unwrapped.id !== 0 && unwrapped.id !== '') {
                    parts.push(name + '.id=' + sanitiseDiscriminator(nested));
                }
            }
            return;
        }

        const value = discriminatorValue(raw);
        if (value === null) return;

        // Pagination / tab slices: keyed even at their default value, because
        // the default IS one of the slices.
        if (name === 'page') {
            if (typeof raw !== 'number') return;
            parts.push(name + '=' + sanitiseDiscriminator(value));
            return;
        }
        if (SLICE_PROP_RE.test(name)) {
            if (typeof raw !== 'string') return;
            parts.push(name + '=' + sanitiseDiscriminator(value));
            return;
        }

        if (!RECORD_PROP_RE.test(name)) return;
        if (raw === 0 || raw === '' || raw === false) return; // create mode
        parts.push(name + '=' + sanitiseDiscriminator(value));
    });

    return parts.length ? '@' + parts.join(',') : '';
}

function componentRoots(doc) {
    if (_passRoots) return _passRoots;
    const all = Array.prototype.slice.call(doc.querySelectorAll('[wire\\:id]'));
    if (_passCache) _passRoots = all;
    return all;
}

/**
 * `<component name>[#ordinal][@record discriminator]`.
 *
 * Memoized PER PASS, never on the node. Livewire morphs a component in place —
 * the element with `wire:id` survives while its `wire:snapshot` attribute is
 * rewritten — so a permanent `node.__fewaAutosaveIdentity` would keep serving
 * the PREVIOUS record's id after the admin switched rows, and every field
 * captured afterwards would be filed under the wrong record. That was safe
 * while the identity was just the component name (which a morph cannot change);
 * it stopped being safe the moment the identity started carrying state.
 */
function componentIdentity(node) {
    if (_passIdentity && _passIdentity.has(node)) return _passIdentity.get(node);

    const parsed = parseSnapshot(node);
    let name = (parsed && parsed.memo && parsed.memo.name) ? String(parsed.memo.name) : null;

    const doc = node.ownerDocument || document;
    const all = componentRoots(doc);
    if (!name) {
        // No snapshot (shouldn't happen on a rendered Livewire root). Fall back to
        // DOCUMENT ORDER, which is at least stable across identical renders —
        // never to wire:id, which changes every request.
        name = 'c' + all.indexOf(node);
    } else {
        const sameName = all.filter((n) => {
            if (n === node) return true;
            const p = parseSnapshot(n);
            return !!(p && p.memo && p.memo.name === name);
        });
        const ordinal = sameName.indexOf(node);
        if (sameName.length > 1 && ordinal > -1) name += '#' + ordinal;
    }

    name += recordDiscriminator(parsed && parsed.data);

    if (_passIdentity) _passIdentity.set(node, name);
    return name;
}

/** Identity without the record discriminator (for name-shape tests). */
function componentBaseName(node) {
    const identity = componentIdentity(node);
    const at = identity.indexOf('@');
    return at === -1 ? identity : identity.slice(0, at);
}

/**
 * Memoized per PASS (see componentIdentity for why not per element). Without
 * any memo, the nameless-checkbox grouping path on access/role-edit (one
 * wire:model shared by ~300 checkboxes) recomputes this O(N^2) times on every
 * 400ms capture tick.
 */
function componentScopeFor(el) {
    if (_passScope && _passScope.has(el)) return _passScope.get(el);
    const chain = componentChain(el);
    const value = chain.length ? chain.map(componentIdentity).join('>') : 'page';
    if (_passScope) _passScope.set(el, value);
    return value;
}

// ---------------------------------------------------------------------------
// Shape detection (unchanged semantics from v1)
// ---------------------------------------------------------------------------

function isMultiSelect(el) {
    return el.tagName.toLowerCase() === 'select' && el.multiple;
}

function cssEscape(value) {
    if (typeof window !== 'undefined' && window.CSS && typeof window.CSS.escape === 'function') {
        return window.CSS.escape(value);
    }
    return String(value).replace(/["\\]/g, '\\$&');
}

/**
 * All capturable members of an input's group (same type) within `root`.
 * Livewire groups radios/checkboxes by shared `name` OR by shared `wire:model`
 * with no name at all (the browser does NOT auto-group nameless radios).
 */
function groupMembers(el, root) {
    const type = (el.type || '').toLowerCase();
    const key = fieldKey(el);
    // Hoisted out of the loop below: componentScopeFor is memoized per element,
    // but recomputing the LEFT-hand side once per sibling was still the hot path
    // on permission grids.
    const myScope = componentScopeFor(el);
    const cacheKey = _passCache
        ? `${type} ${el.name || ''} ${key || ''} ${myScope}`
        : null;
    if (cacheKey && _passCache.has(cacheKey)) return _passCache.get(cacheKey);

    const out = [];
    if (el.name) {
        root.querySelectorAll(`input[type="${type}"][name="${cssEscape(el.name)}"]`).forEach((sib) => {
            if (!isExcluded(sib, root)) out.push(sib);
        });
    } else if (key) {
        root.querySelectorAll(`input[type="${type}"]`).forEach((sib) => {
            if (isExcluded(sib, root)) return;
            if (fieldKey(sib) === key && componentScopeFor(sib) === myScope) out.push(sib);
        });
    }

    const result = out.length ? out : [el];
    if (cacheKey) _passCache.set(cacheKey, result);
    return result;
}

function classifyKind(el, root) {
    const type = (el.type || '').toLowerCase();
    if (type === 'radio') return 'radio';
    if (type === 'checkbox') {
        if ((el.name && el.name.endsWith('[]')) || groupMembers(el, root).length > 1) {
            return 'checkboxgroup';
        }
        return 'bool';
    }
    if (isMultiSelect(el)) return 'multiselect';
    return 'scalar';
}

function storageFieldKey(el, root, kind) {
    const key = fieldKey(el);
    if (!key) return null;
    return `${componentScopeFor(el)}|${kind}:${key}`;
}

/** Inverse of storageFieldKey. */
function splitStoreKey(storeKey) {
    const bar = String(storeKey).indexOf('|');
    const colon = bar === -1 ? -1 : String(storeKey).indexOf(':', bar + 1);
    if (bar === -1 || colon === -1) return { scope: '', kind: '', key: String(storeKey) };
    return {
        scope: storeKey.slice(0, bar),
        kind: storeKey.slice(bar + 1, colon),
        key: storeKey.slice(colon + 1),
    };
}

// ---------------------------------------------------------------------------
// Value read/write helpers (shape-aware)
// ---------------------------------------------------------------------------

function readKindValue(el, root, kind) {
    switch (kind) {
        case 'radio': {
            const selected = groupMembers(el, root).find((r) => r.checked);
            return selected ? selected.value : null;
        }
        case 'checkboxgroup': {
            const out = [];
            groupMembers(el, root).forEach((b) => { if (b.checked) out.push(b.value); });
            return out;
        }
        case 'bool':
            return el.checked;
        case 'multiselect': {
            const out = [];
            Array.prototype.forEach.call(el.options, (o) => { if (o.selected) out.push(o.value); });
            return out;
        }
        case 'trix':
            return el.value;
        case 'scalar':
        default:
            return el.value;
    }
}

/**
 * Push HTML back into a Trix editor.
 *
 * Order matters: seed the hidden input first (so a JS-off / Trix-not-loaded page
 * still gets the value into the field Livewire reads), then let Trix re-parse it
 * so the user actually SEES the restored text, then fire `trix-change` — the
 * event the shared trix-editor component listens for to write `input.value` into
 * its entangled Livewire property.
 */
function applyTrixValue(editor, input, html) {
    const value = html == null ? '' : String(html);
    if (input) input.value = value;

    const api = editor && editor.editor;
    if (api && typeof api.loadHTML === 'function') {
        try { api.loadHTML(value); } catch (_) {}
    } else if (input) {
        input.value = value;
    }

    if (editor && typeof editor.dispatchEvent === 'function') {
        editor.dispatchEvent(new Event('trix-change', { bubbles: true }));
    }
    if (input && typeof input.dispatchEvent === 'function') {
        input.dispatchEvent(new Event('input', { bubbles: true }));
        input.dispatchEvent(new Event('change', { bubbles: true }));
    }
}

function applyKindValue(target, root, kind, value) {
    const el = target.el;
    switch (kind) {
        case 'trix':
            applyTrixValue(target.editor, el, value);
            break;
        case 'radio': {
            groupMembers(el, root).forEach((r) => {
                const shouldCheck = r.value === value;
                if (r.checked !== shouldCheck) {
                    r.checked = shouldCheck;
                    r.dispatchEvent(new Event('input', { bubbles: true }));
                    r.dispatchEvent(new Event('change', { bubbles: true }));
                }
            });
            break;
        }
        case 'checkboxgroup': {
            const arr = Array.isArray(value) ? value : [];
            groupMembers(el, root).forEach((b) => {
                const shouldCheck = arr.includes(b.value);
                if (b.checked !== shouldCheck) {
                    b.checked = shouldCheck;
                    b.dispatchEvent(new Event('input', { bubbles: true }));
                    b.dispatchEvent(new Event('change', { bubbles: true }));
                }
            });
            break;
        }
        case 'bool':
            el.checked = !!value;
            el.dispatchEvent(new Event('input', { bubbles: true }));
            el.dispatchEvent(new Event('change', { bubbles: true }));
            break;
        case 'multiselect': {
            const arr = Array.isArray(value) ? value : [];
            Array.prototype.forEach.call(el.options, (o) => { o.selected = arr.includes(o.value); });
            el.dispatchEvent(new Event('input', { bubbles: true }));
            el.dispatchEvent(new Event('change', { bubbles: true }));
            break;
        }
        case 'scalar':
        default:
            el.value = value;
            el.dispatchEvent(new Event('input', { bubbles: true }));
            el.dispatchEvent(new Event('change', { bubbles: true }));
            break;
    }
}

function valuesEqual(a, b) {
    if (Array.isArray(a) && Array.isArray(b)) {
        if (a.length !== b.length) return false;
        const sa = [...a].sort();
        const sb = [...b].sort();
        return sa.every((v, i) => v === sb[i]);
    }
    return a === b;
}

function unwrapStored(entry) {
    return (entry && typeof entry === 'object' && 'value' in entry) ? entry.value : entry;
}

// ---------------------------------------------------------------------------
// DOM map — every capturable field currently on the page
// ---------------------------------------------------------------------------

/** Locate each <trix-editor> and its paired hidden backing <input>. */
function trixTargets(root) {
    const out = [];
    const editors = root.querySelectorAll('trix-editor');
    Array.prototype.forEach.call(editors, (editor) => {
        if (editor.closest && editor.closest('[data-skip-autosave]')) return;
        const inputId = editor.getAttribute('input');
        let input = null;
        if (inputId) {
            try { input = root.querySelector('#' + cssEscape(inputId)); } catch (_) {}
            if (!input && root.ownerDocument) input = root.ownerDocument.getElementById(inputId);
        }
        if (!input && editor.parentElement) {
            input = editor.parentElement.querySelector('input[type="hidden"]');
        }
        if (!input) return;
        const idKey = inputId || input.id || input.name;
        if (!idKey) return;
        if (isConfidentialKey(idKey)) return;
        out.push({
            storeKey: `${componentScopeFor(editor)}|trix:${idKey}`,
            el: input,
            editor,
            kind: 'trix',
        });
    });
    return out;
}

function buildDomMap(root) {
    return runInPass(() => {
        const map = new Map();
        const elements = root.querySelectorAll('input, textarea, select');
        Array.prototype.forEach.call(elements, (el) => {
            if (isExcluded(el, root)) return;
            const kind = classifyKind(el, root);
            const storeKey = storageFieldKey(el, root, kind);
            if (!storeKey) return;
            if (!map.has(storeKey)) map.set(storeKey, { el, kind, storeKey });
        });
        trixTargets(root).forEach((t) => {
            if (!map.has(t.storeKey)) map.set(t.storeKey, t);
        });
        return map;
    });
}

function readTargetValue(target, root) {
    return readKindValue(target.el, root, target.kind);
}

/** { storeKey: {kind, value} } for everything currently on the page. */
function collectFields(root) {
    const fields = {};
    buildDomMap(root).forEach((target, storeKey) => {
        fields[storeKey] = { kind: target.kind, value: readTargetValue(target, root) };
    });
    return fields;
}

// ---------------------------------------------------------------------------
// Indexed / repeater rows
// ---------------------------------------------------------------------------

// Greedy prefix so the INNERMOST numeric segment is the row index:
// "a.0.b.1.c" → prefix "a.0.b", index "1".
const INDEXED_RE = /^(.*)\.(\d+)(?:\.(.*))?$/;

/** null when the key is not part of an indexed group. */
function indexedGroup(storeKey) {
    const parts = splitStoreKey(storeKey);
    const m = INDEXED_RE.exec(parts.key);
    if (!m) return null;
    return { group: parts.scope + '|' + m[1], index: m[2] };
}

function addToGroupMap(map, info) {
    if (!map.has(info.group)) map.set(info.group, new Set());
    map.get(info.group).add(info.index);
}

function setsEqual(a, b) {
    if (!a || !b) return false;
    if (a.size !== b.size) return false;
    for (const v of a) if (!b.has(v)) return false;
    return true;
}

/** Treat blank string / null / undefined / false / [] as "nothing is there". */
function isEmptyValue(value) {
    if (value === null || value === undefined || value === false) return true;
    if (Array.isArray(value)) return value.length === 0;
    return String(value).trim() === '';
}

/**
 * Does this field already hold something the server put there?
 *
 * Only used by the `emptyOnly` rule, which exists to tell "Add" (dialog opens
 * blank → offering the draft is the feature) from "Edit" (dialog opens
 * populated from the database → offering the draft would overwrite a real
 * record). It is NOT the same question as isEmptyValue.
 *
 * A CHECKBOX is the difference. `isEmptyValue(false)` is true — correct for
 * "is there anything worth recovering here", flatly wrong for "did the server
 * populate this". An unchecked box is a definite state the server chose, not a
 * blank waiting to be filled, so under the old test every `bool` field slipped
 * straight past `emptyOnly` and row A's `is_active: true` landed on row B.
 * AdBanner/AdBannerManagerPage carries four such checkboxes.
 *
 * Every other kind reports emptiness honestly: an unselected radio reads null,
 * an empty checkbox group / multiselect reads [], a blank input reads ''.
 */
function isOccupied(target, current) {
    if (target && target.kind === 'bool') return true;
    return !isEmptyValue(current);
}

// ---------------------------------------------------------------------------
// Restore planning
// ---------------------------------------------------------------------------

/**
 * Work out what can ACTUALLY be restored right now.
 *
 * Never counts a field that is absent from the DOM (inactive tab / closed modal),
 * already equal to what's on screen, or part of an indexed group we cannot
 * position-match with confidence.
 *
 * Indexed groups need BOTH guards:
 *   (a) the stored index set equals the DOM's, and
 *   (b) every DOM cell in the group is currently EMPTY.
 * (a) alone is not enough — delete row B from [A,B,C] and add a fresh row and the
 * DOM is back to indices {0,1,2}, so a set-equality test happily writes B's text
 * into C's row. (b) closes that: a repeater is only refilled when there is
 * nothing on screen to destroy. Partially-filled repeaters are skipped whole.
 *
 * `opts.emptyOnly` is a Set of storeKeys that additionally require an empty DOM
 * value. The re-plan pass (fields that appeared AFTER the initial page render,
 * e.g. when a modal opens) uses it so a draft is offered into a blank "Add"
 * dialog but never over the top of an "Edit" dialog the server just populated.
 */
function planRestore(root, fields, opts) {
    // Wrapped in a pass so the component-identity / group-membership memos live
    // for the whole plan. planRestore is a pure read of the DOM, so nothing it
    // does can invalidate them mid-flight; without this the snapshot parsing
    // behind every readTargetValue would run once per stored field.
    return runInPass(() => planRestoreInPass(root, fields, opts));
}

function planRestoreInPass(root, fields, opts) {
    const emptyOnly = (opts && opts.emptyOnly) || null;
    const domMap = buildDomMap(root);
    const storedGroups = new Map();
    const domGroups = new Map();
    const groupHasContent = new Set();

    Object.keys(fields || {}).forEach((k) => {
        const g = indexedGroup(k);
        if (g) addToGroupMap(storedGroups, g);
    });
    domMap.forEach((target, k) => {
        const g = indexedGroup(k);
        if (!g) return;
        addToGroupMap(domGroups, g);
        if (!isEmptyValue(readTargetValue(target, root))) groupHasContent.add(g.group);
    });

    const restorable = [];
    let missing = 0;
    let unchanged = 0;
    let rowMismatch = 0;
    let notEmpty = 0;

    Object.keys(fields || {}).forEach((storeKey) => {
        const stored = unwrapStored(fields[storeKey]);
        // A stored EMPTY value carries nothing to recover, so it must never be
        // reported as "saved but out of reach" — that would put a permanent,
        // meaningless skipped-count on the banner of any page with blank inputs.
        const worthRecovering = !isEmptyValue(stored);

        const target = domMap.get(storeKey);
        if (!target) {
            if (worthRecovering) missing++;
            return;
        }

        const current = readTargetValue(target, root);
        if (valuesEqual(current, stored)) { unchanged++; return; }

        const g = indexedGroup(storeKey);
        if (g) {
            if (!setsEqual(storedGroups.get(g.group), domGroups.get(g.group))
                || groupHasContent.has(g.group)) {
                if (worthRecovering) rowMismatch++;
                return;
            }
        }

        if (emptyOnly && emptyOnly.has(storeKey) && isOccupied(target, current)) {
            if (worthRecovering) notEmpty++;
            return;
        }

        restorable.push({ storeKey, target, value: stored });
    });

    return {
        restorable,
        missing,
        unchanged,
        rowMismatch,
        notEmpty,
        // What the banner reports as "saved but not reachable from here".
        skipped: missing + rowMismatch + notEmpty,
        count: restorable.length,
    };
}

function restoreFields(root, fields, opts) {
    const plan = planRestore(root, fields, opts);
    plan.restorable.forEach(({ target, value }) => {
        // For <x-admin.select> (Alpine adminSelect) `target.el` is the native
        // <select> behind the custom UI; the bubbling `change` we always dispatch
        // drives both Alpine's label sync and wire:model.
        applyKindValue(target, root, target.kind, value);
    });
    return plan.count;
}

// ---------------------------------------------------------------------------
// Capture (debounced, MERGE not replace)
// ---------------------------------------------------------------------------

function scheduleCapture(root) {
    if (_saveTimer) clearTimeout(_saveTimer);
    _saveTimer = setTimeout(() => {
        captureNow(root);
    }, DEBOUNCE_MS);
}

/**
 * MERGE the fields currently on screen over whatever was already stored — except
 * for indexed groups that ARE on screen, which are REBUILT from the DOM.
 *
 * Plain merging would destroy a draft the moment the user switched tabs or closed
 * a modal (fields that left the DOM would vanish from the snapshot), so merging
 * is the default. But a plain merge never deletes, and Livewire REINDEXES a
 * repeater when a row is removed: delete row 2 of 3 and the stored entry keeps an
 * orphan `…2.value` forever, so the index-set check can never match again and the
 * whole repeater stays unrestorable for the full 24h TTL. Rebuilding only the
 * groups that are currently rendered gives us both: absent groups are preserved,
 * present groups exactly mirror the DOM.
 */
function captureNow(root) {
    const fresh = collectFields(root);
    if (!Object.keys(fresh).length) return null;

    const scope = scopeOf(root);
    const pathname = locationKey();
    const previous = readEntry(scope, pathname);
    const previousFields = (previous && previous.fields) || {};

    // Indexed groups represented in this capture — rebuild these wholesale.
    const rebuilt = new Set();
    Object.keys(fresh).forEach((k) => {
        const g = indexedGroup(k);
        if (g) rebuilt.add(g.group);
    });

    const kept = {};
    Object.keys(previousFields).forEach((k) => {
        const g = indexedGroup(k);
        if (g && rebuilt.has(g.group)) return; // stale row from before a deletion
        kept[k] = previousFields[k];
    });

    const merged = Object.assign(kept, fresh);
    writeEntry(scope, pathname, merged);
    return merged;
}

// ---------------------------------------------------------------------------
// Banner
// ---------------------------------------------------------------------------

function i18nFor(root) {
    const get = (attr, fallback) => {
        const raw = (root && root.getAttribute) ? root.getAttribute(attr) : null;
        const val = raw == null ? '' : String(raw).trim();
        return val || fallback;
    };
    return {
        message: get('data-autosave-i18n-message', DEFAULT_I18N.message),
        restore: get('data-autosave-i18n-restore', DEFAULT_I18N.restore),
        discard: get('data-autosave-i18n-discard', DEFAULT_I18N.discard),
        attachments: get('data-autosave-i18n-attachments', DEFAULT_I18N.attachments),
        skipped: get('data-autosave-i18n-skipped', DEFAULT_I18N.skipped),
        saveFailed: get('data-autosave-i18n-save-failed', DEFAULT_I18N.saveFailed),
        sessionExpired: get('data-autosave-i18n-session-expired', DEFAULT_I18N.sessionExpired),
        offline: get('data-autosave-i18n-offline', DEFAULT_I18N.offline),
        draftKept: get('data-autosave-i18n-draft-kept', DEFAULT_I18N.draftKept),
        dismiss: get('data-autosave-i18n-dismiss', DEFAULT_I18N.dismiss),
    };
}

function hasAttachmentInputs(root) {
    return !!root.querySelector('input[type="file"]');
}

/**
 * Tenant-admin design tokens only: bg-surface-alt / border-border / text-text,
 * Restore on bg-brand-primary. Sharp edges (no radius), no `dark:` variants.
 * These class strings are picked up by Tailwind because app.css declares
 * `@source '../**\/*.js'`.
 */
function buildBanner(root, plan, i18n, onRestore, onDiscard) {
    const banner = document.createElement('div');
    banner.setAttribute('role', 'alert');
    banner.setAttribute('data-autosave-banner', '');
    banner.setAttribute('data-autosave-count', String(plan.count));
    banner.setAttribute('data-autosave-skipped', String(plan.skipped));
    banner.className = 'mb-4 flex flex-wrap items-center gap-3 border border-border border-l-4 border-l-brand-primary bg-surface-alt px-4 py-2.5 text-sm text-text';

    const msg = document.createElement('span');
    msg.className = 'flex-1 min-w-[12rem] leading-snug';
    msg.setAttribute('data-autosave-message', '');
    msg.textContent = String(i18n.message).replace(':count', String(plan.count));
    banner.appendChild(msg);

    // Never let the banner imply Restore recovers everything: fields on a closed
    // modal / inactive tab, and repeaters we refused to position-match, are still
    // in the draft but out of reach from here.
    if (plan.skipped > 0) {
        const note = document.createElement('span');
        note.className = 'w-full text-xs text-text-muted';
        note.setAttribute('data-autosave-skipped-note', '');
        note.textContent = String(i18n.skipped).replace(':count', String(plan.skipped));
        banner.appendChild(note);
    }

    if (hasAttachmentInputs(root)) {
        const note = document.createElement('span');
        note.className = 'w-full text-xs text-text-muted';
        note.setAttribute('data-autosave-attachment-note', '');
        note.textContent = i18n.attachments;
        banner.appendChild(note);
    }

    const btnRestore = document.createElement('button');
    btnRestore.type = 'button';
    btnRestore.setAttribute('data-autosave-restore', '');
    btnRestore.className = 'inline-flex items-center gap-1.5 bg-brand-primary px-3 py-1.5 text-xs font-semibold text-white hover:bg-brand-primary/90 focus:outline-none focus:ring-2 focus:ring-brand-primary/40';
    btnRestore.textContent = i18n.restore;
    btnRestore.addEventListener('click', () => {
        onRestore();
        banner.remove();
    });

    const btnDiscard = document.createElement('button');
    btnDiscard.type = 'button';
    btnDiscard.setAttribute('data-autosave-discard', '');
    btnDiscard.className = 'inline-flex items-center gap-1.5 border border-border px-3 py-1.5 text-xs font-semibold text-text hover:border-brand-primary hover:text-brand-primary focus:outline-none focus:ring-2 focus:ring-brand-primary/40';
    btnDiscard.textContent = i18n.discard;
    btnDiscard.addEventListener('click', () => {
        onDiscard();
        banner.remove();
    });

    banner.appendChild(btnRestore);
    banner.appendChild(btnDiscard);
    return banner;
}

// ---------------------------------------------------------------------------
// Banner lifecycle + re-planning
//
// The banner cannot be a one-shot decision taken at DOMContentLoaded. The Forms
// builder gates its entire field editor and options repeater behind
// `@if ($showFieldModal)`, so on a post-crash reload those inputs are simply not
// in the DOM: a one-shot plan counts them `missing` and every keystroke the admin
// typed into that dialog stays in localStorage, unreachable, until it expires.
// We therefore re-plan whenever the DOM gains nodes (Livewire `morphed`, plus a
// MutationObserver for Alpine-driven reveals) and show/update/remove the banner
// accordingly.
//
// Fields that appear LATE are held to a stricter rule (`emptyOnly`): they are
// only offered when the DOM value is blank. That is what separates "Add field"
// (dialog opens empty → offer the draft) from "Edit field" (dialog opens
// populated from the database → do not offer to overwrite it).
// ---------------------------------------------------------------------------

const REPLAN_DEBOUNCE_MS = 150;

let _initialDomKeys = null;  // storeKeys present when this page view was first planned
let _replanTimer = null;
let _observer = null;
let _suppressReplan = 0;     // our own banner DOM edits must not feed back

function lateKeySet(root) {
    if (!_initialDomKeys) return null;
    const late = new Set();
    buildDomMap(root).forEach((_t, k) => {
        if (!_initialDomKeys.has(k)) late.add(k);
    });
    return late.size ? late : null;
}

function removeBanner(root) {
    const existing = root.querySelector('[data-autosave-banner]');
    if (!existing) return;
    _suppressReplan++;
    existing.remove();
    _suppressReplan--;
}

/**
 * Re-evaluate and render. Safe to call repeatedly; it inserts, replaces or
 * removes the banner so the count on screen is always the truth right now.
 */
function renderBanner(root) {
    const scope = scopeOf(root);
    const pathname = locationKey();
    const entry = readEntry(scope, pathname);

    if (!entry || !entry.fields || Object.keys(entry.fields).length === 0) {
        removeBanner(root);
        return null;
    }

    const opts = { emptyOnly: lateKeySet(root) };
    if (!_initialDomKeys) {
        _initialDomKeys = new Set(buildDomMap(root).keys());
        opts.emptyOnly = null;
    }

    const plan = planRestore(root, entry.fields, opts);
    if (plan.count === 0) {
        removeBanner(root);
        return null;
    }

    const banner = buildBanner(
        root,
        plan,
        i18nFor(root),
        () => {
            restoreFields(root, entry.fields, { emptyOnly: opts.emptyOnly });
            // Keep the entry — a second accidental refresh still offers restore,
            // and fields still out of reach stay recoverable when they appear.
        },
        () => {
            clearEntry(scope, pathname);
            _suppressReplan++;
            try { stopReplanWatchers(); } finally { _suppressReplan--; }
        }
    );

    _suppressReplan++;
    try {
        removeBanner(root);
        root.insertBefore(banner, root.firstChild);
    } finally {
        _suppressReplan--;
    }
    return banner;
}

function scheduleReplan(root) {
    if (_suppressReplan > 0) return;
    if (_replanTimer) clearTimeout(_replanTimer);
    _replanTimer = setTimeout(() => {
        _replanTimer = null;
        renderBanner(root);
    }, REPLAN_DEBOUNCE_MS);
}

function startReplanWatchers(root) {
    if (_observer) return;

    const livewire = window.Livewire;
    if (livewire && typeof livewire.hook === 'function' && !livewire.__fewaAutosaveMorphHook) {
        livewire.__fewaAutosaveMorphHook = true;
        // 'morphed' fires once per component after its DOM has been patched —
        // exactly when a `@if`-gated modal or tab panel appears.
        livewire.hook('morphed', () => scheduleReplan(root));
    }

    if (typeof MutationObserver !== 'function') return;
    _observer = new MutationObserver((records) => {
        // Only structural changes can bring a previously-absent field into view.
        for (let i = 0; i < records.length; i++) {
            if (records[i].addedNodes && records[i].addedNodes.length) {
                scheduleReplan(root);
                return;
            }
        }
    });
    _observer.observe(root, { childList: true, subtree: true });
}

function stopReplanWatchers() {
    if (_observer) {
        _observer.disconnect();
        _observer = null;
    }
    if (_replanTimer) {
        clearTimeout(_replanTimer);
        _replanTimer = null;
    }
}

/**
 * Show the banner if anything can be restored, and keep watching for fields that
 * only appear later. `immediate` skips the settle timeout (tests).
 */
function maybeShowRestoreBanner(root, immediate) {
    removeBanner(root);

    // Collapse overlapping schedulers into ONE trailing evaluation: init()
    // (DOMContentLoaded) and reinit() (livewire:navigated) both run on the initial
    // page load, so without this both timeouts fire and insert two banners. (BUG 1)
    if (_bannerTimer) {
        clearTimeout(_bannerTimer);
        _bannerTimer = null;
    }

    const entry = readEntry(scopeOf(root), locationKey());
    if (!entry || !entry.fields || Object.keys(entry.fields).length === 0) {
        stopReplanWatchers();
        return null;
    }

    const evaluate = () => {
        _bannerTimer = null;
        const banner = renderBanner(root);
        startReplanWatchers(root);
        return banner;
    };

    if (immediate) return evaluate();

    // Give Alpine/Livewire a tick to settle before comparing.
    _bannerTimer = setTimeout(evaluate, 50);
    return null;
}

// ---------------------------------------------------------------------------
// Save-failure notice
//
// Resolved from the document on every call rather than captured in a closure:
// the hooks below are registered once, but `livewire:navigated` replaces the
// whole [data-autosave-root] element, so a captured reference goes stale after
// the first SPA navigation.
// ---------------------------------------------------------------------------

function currentRoot() {
    if (typeof document === 'undefined') return null;
    return document.querySelector('[data-autosave-root]');
}

function clearSaveError(rootArg) {
    const root = rootArg || currentRoot();
    if (!root) return;
    const existing = root.querySelector('[data-autosave-error]');
    if (!existing) return;
    _suppressReplan++;
    try { existing.remove(); } finally { _suppressReplan--; }
}

/**
 * Tell the admin, in words, that the save did not land.
 *
 * Before this the draft was correctly KEPT on failure but nothing said so, which
 * made "expired session, nothing saved" look exactly like "not saved yet" — the
 * failure mode being that someone closes the tab believing their work is safe.
 *
 * `draftKept` is appended only when a draft genuinely exists, so the notice
 * never promises a recovery that isn't there.
 */
function renderSaveError(root, status, draftKept) {
    if (!root) return null;
    const i18n = i18nFor(root);

    let text;
    if (status === 419) {
        text = i18n.sessionExpired;
    } else if (!status || status === 503 || status === 0) {
        text = i18n.offline;
    } else {
        text = String(i18n.saveFailed).replace(':status', String(status));
    }

    const notice = document.createElement('div');
    notice.setAttribute('role', 'alert');
    notice.setAttribute('data-autosave-error', '');
    notice.setAttribute('data-autosave-error-status', status == null ? '' : String(status));
    notice.className = 'mb-4 flex flex-wrap items-center gap-3 border border-border border-l-4 border-l-status-danger bg-surface-alt px-4 py-2.5 text-sm text-text';

    const msg = document.createElement('span');
    msg.className = 'flex-1 min-w-[12rem] leading-snug';
    msg.setAttribute('data-autosave-error-message', '');
    msg.textContent = text;
    notice.appendChild(msg);

    if (draftKept) {
        const note = document.createElement('span');
        note.className = 'w-full text-xs text-text-muted';
        note.setAttribute('data-autosave-error-draft-note', '');
        note.textContent = i18n.draftKept;
        notice.appendChild(note);
    }

    const dismiss = document.createElement('button');
    dismiss.type = 'button';
    dismiss.setAttribute('data-autosave-error-dismiss', '');
    dismiss.className = 'inline-flex items-center gap-1.5 border border-border px-3 py-1.5 text-xs font-semibold text-text hover:border-brand-primary hover:text-brand-primary focus:outline-none focus:ring-2 focus:ring-brand-primary/40';
    dismiss.textContent = i18n.dismiss;
    dismiss.addEventListener('click', () => clearSaveError(root));
    notice.appendChild(dismiss);

    _suppressReplan++;
    try {
        clearSaveError(root);
        root.insertBefore(notice, root.firstChild);
    } finally {
        _suppressReplan--;
    }
    return notice;
}

/**
 * A failed request: warn ONLY if the admin actually has work at risk.
 *
 * The hook below is request-global, so it also sees background traffic —
 * `wire:poll` is used by eight views, one of them the layout-wide SMS status
 * indicator ticking every 300s. Announcing "your changes could NOT be saved" to
 * someone who has typed nothing is the exact wolf-cry this module's docblock
 * warns about, and it would train admins to ignore the one notice that matters.
 *
 * "At risk" is deliberately broader than "a draft is stored": the capture timer
 * is 400ms, so a keystroke made moments before the failure may still be sitting
 * in the debounce. Both states count, and BOTH are read BEFORE we capture —
 * otherwise capturing first would manufacture the very draft whose existence we
 * then report, so an untouched page would claim "your typing is still stored"
 * and be handed a fresh localStorage entry it never asked for.
 */
function handleSaveFailure(status) {
    const root = currentRoot();
    if (!root) return null;

    const pendingEdit = _saveTimer !== null;
    const existing = readEntry(scopeOf(root), locationKey());
    const hadDraft = !!(existing && existing.fields && Object.keys(existing.fields).length);

    if (!pendingEdit && !hadDraft) return null;

    // Only now flush the debounce: the keystroke that prompted this save must
    // not be lost, and a failed save is precisely when it matters most.
    if (_saveTimer) {
        clearTimeout(_saveTimer);
        _saveTimer = null;
    }
    const fields = captureNow(root);
    const draftKept = hadDraft || !!(fields && Object.keys(fields).length);

    return renderSaveError(root, status, draftKept);
}

/**
 * The COMMIT hook cannot see the status: livewire.esm.js:7954 invokes its `fail`
 * as `fail()` with no arguments. Only the REQUEST hook forwards
 * `{status, content, preventDefault}` — :8130 for a network error (503) and
 * :8149 for a non-2xx response — and 419-vs-500 is the whole point of the
 * message. We never call preventDefault(): Livewire's own page-expiry handling
 * and failure modal must behave exactly as they did before.
 */
function registerLivewireFailureHook() {
    const livewire = window.Livewire;
    if (!livewire || typeof livewire.hook !== 'function') return;
    if (livewire.__fewaAutosaveFailHook) return;
    livewire.__fewaAutosaveFailHook = true;

    livewire.hook('request', ({ fail }) => {
        if (typeof fail !== 'function') return;
        fail((payload) => {
            handleSaveFailure(payload ? payload.status : undefined);
        });
    });
}

// ---------------------------------------------------------------------------
// Clear-on-save: Livewire commit hook
// ---------------------------------------------------------------------------

function registerLivewireHook(root) {
    const livewire = window.Livewire;
    if (!livewire || typeof livewire.hook !== 'function') return;

    livewire.hook('commit', ({ commit, succeed }) => {
        // Any successful round-trip proves the session and the connection are
        // healthy again, so retire a previous failure notice — including for a
        // commit we would never clear the draft for.
        succeed(() => clearSaveError());

        // We do NOT gate on the method NAME. (B4 data-loss guard.) A save-method
        // prefix regex over-matches inline sub-actions (updateEmail/saveItem/…)
        // that succeed IN-PLACE on a page that ALSO has a main-form draft. The only
        // reliable "the whole form was committed" signal is a REDIRECT.
        const calls = (commit && commit.calls) ? commit.calls : [];
        if (calls.length === 0) return;

        succeed(({ snapshot, effects }) => {
            // B1 guard: never treat "no errors in memo" as success on its own —
            // Livewire only writes memo.errors for public component PROPERTIES, so
            // a failed save can return 200 with an EMPTY memo.errors. Combined with
            // the redirect gate this is safe: failed saves do NOT redirect.
            let parsedSnapshot = null;
            try {
                parsedSnapshot = (typeof snapshot === 'string') ? JSON.parse(snapshot) : snapshot;
            } catch (_) {}

            const hasMemoErrors = parsedSnapshot
                && parsedSnapshot.memo
                && parsedSnapshot.memo.errors
                && Object.keys(parsedSnapshot.memo.errors).length > 0;

            if (hasMemoErrors) return;

            // A REDIRECT is still the only "the whole form was committed" signal.
            // Everything else — inline sub-actions, a row opening via
            // wire:click="edit(5)", and every wire:poll tick on the page — leaves
            // the draft strictly alone.
            //
            // A v3 attempt to prune "fields the server has accepted" here was
            // REVERTED as a net regression, and the reasoning is recorded so it
            // is not re-attempted: this callback fires for every non-redirecting
            // commit on the page, INCLUDING commits from unrelated sibling
            // components. dashboard.blade.php:296 renders
            // <livewire:admin.sms-status-indicator>, whose wire:init="loadStatus"
            // + wire:poll.300s="refreshStatus" are NAMED methods and therefore
            // produce commit.calls entries (unlike $refresh, which commits as
            // $commit with none). So the prune ran on page load and then every
            // 300s on EVERY admin page — every 2s on the id-card generator.
            //
            // And its premise was simply false. Capture reads the DOM, so
            // "stored == DOM" is the STEADY STATE of everything the admin has
            // typed once the 400ms debounce has fired — not evidence the server
            // accepted it. The prune therefore deleted live drafts on a timer:
            // B4's data loss through a different door. Nuisance (a saved row's
            // draft lingering for the 24h TTL) must never be traded for data loss.
            if (!effects || !effects.redirect) return;

            markPendingClear(scopeOf(currentRoot() || root), locationKey());
        });
    });
}

// ---------------------------------------------------------------------------
// Logout: drop this identity's drafts before the session ends
// ---------------------------------------------------------------------------

function registerLogoutHook(root) {
    if (document.__fewaAutosaveLogoutBound) return;
    document.__fewaAutosaveLogoutBound = true;
    // Capture phase + `submit` on the document: the logout <form> lives in the
    // layout header, OUTSIDE [data-autosave-root], so a root-scoped listener
    // would never see it.
    document.addEventListener('submit', (e) => {
        const form = e.target;
        if (!form || !form.matches || !form.matches('[data-autosave-logout]')) return;
        clearScope(scopeOf(root));
    }, true);
}

// ---------------------------------------------------------------------------
// Main init
// ---------------------------------------------------------------------------

/**
 * Forget everything remembered about the previous page view. MUST run before the
 * first plan of a new view, or `_initialDomKeys` from the old page would mark the
 * new page's fields as "late" and hold them to the empty-only rule.
 */
function resetPageState() {
    stopReplanWatchers();
    _initialDomKeys = null;
}

function init() {
    const root = document.querySelector('[data-autosave-root]');
    if (!root) return;

    resetPageState();

    // Reclaim expired / legacy / unparseable entries BEFORE anything reads or
    // writes, so a quota exhausted by stale drafts can't silently kill autosave.
    // This never touches other identities' drafts — see gcSweep's docblock.
    gcSweep(scopeOf(root));

    root.addEventListener('input', (e) => {
        const el = e.target;
        if (!el || !['INPUT', 'TEXTAREA', 'SELECT'].includes(el.tagName)) return;
        if (isExcluded(el, root)) return;
        scheduleCapture(root);
    });

    root.addEventListener('change', (e) => {
        const el = e.target;
        if (!el || !['INPUT', 'TEXTAREA', 'SELECT'].includes(el.tagName)) return;
        if (isExcluded(el, root)) return;
        scheduleCapture(root);
    });

    // Trix writes into a hidden input, which fires no input/change events — the
    // editor's own bubbling `trix-change` is the only capture signal there is.
    root.addEventListener('trix-change', () => scheduleCapture(root));

    // Consume any pending-clear left by a successful save that redirected here
    // (full-page redirect lands on DOMContentLoaded). Must run BEFORE the banner
    // check so a just-cleared draft doesn't momentarily offer restore. (BUG 2)
    consumePendingClear();

    maybeShowRestoreBanner(root);
    registerLivewireHook(root);
    registerLivewireFailureHook();
    registerLogoutHook(root);
}

function reinit() {
    consumePendingClear();

    const root = document.querySelector('[data-autosave-root]');
    if (!root) return;
    resetPageState();
    gcSweep(scopeOf(root));
    maybeShowRestoreBanner(root);
}

if (typeof document !== 'undefined') {
    document.addEventListener('DOMContentLoaded', init);
    document.addEventListener('livewire:navigated', reinit);
}

// ---------------------------------------------------------------------------
// Exports — consumed by tests/js/admin-autosave.test.js. The module is still
// imported purely for its side effects by resources/js/app.js.
// ---------------------------------------------------------------------------

export {
    STORAGE_ROOT,
    STORAGE_PREFIX,
    STORAGE_VERSION,
    PENDING_CLEAR_KEY,
    MAX_AGE_MS,
    DEFAULT_I18N,
    scopeOf,
    normalizedSearch,
    locationKey,
    recordDiscriminator,
    unwrapLivewireValue,
    componentBaseName,
    isOccupied,
    handleSaveFailure,
    renderSaveError,
    clearSaveError,
    registerLivewireFailureHook,
    registerLivewireHook,
    storageKey,
    readEntry,
    writeEntry,
    clearEntry,
    clearScope,
    gcSweep,
    evictOtherScopes,
    markPendingClear,
    consumePendingClear,
    fieldKey,
    keyTokens,
    isConfidentialKey,
    isConfidentialElement,
    isFilterKey,
    isListContext,
    isEmptyValue,
    isExcluded,
    componentScopeFor,
    storageFieldKey,
    splitStoreKey,
    indexedGroup,
    buildDomMap,
    collectFields,
    captureNow,
    planRestore,
    restoreFields,
    applyTrixValue,
    maybeShowRestoreBanner,
    renderBanner,
    startReplanWatchers,
    stopReplanWatchers,
    resetPageState,
    REPLAN_DEBOUNCE_MS,
    trixTargets,
    init,
    reinit,
};
