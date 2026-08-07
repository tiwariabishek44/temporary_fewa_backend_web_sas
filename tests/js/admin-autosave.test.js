/**
 * Unit tests for resources/js/admin-autosave.js.
 *
 * The module is pure DOM + Web Storage, so jsdom exercises the real code paths —
 * no mocking of the module itself. Every test below pins a behaviour the Forms
 * module depends on; several of them (Trix capture, indexed-row match-or-skip,
 * merge-don't-replace) encode the exact bugs that made the builder page store
 * nothing useful before.
 */

import { beforeEach, describe, expect, it, vi } from 'vitest';

import {
    STORAGE_PREFIX,
    PENDING_CLEAR_KEY,
    STORAGE_VERSION,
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
    clearSaveError,
    registerLivewireFailureHook,
    registerLivewireHook,
    consumePendingClear,
    storageKey,
    readEntry,
    writeEntry,
    clearScope,
    gcSweep,
    evictOtherScopes,
    isConfidentialKey,
    isFilterKey,
    isListContext,
    isEmptyValue,
    isExcluded,
    componentScopeFor,
    collectFields,
    captureNow,
    planRestore,
    restoreFields,
    applyTrixValue,
    maybeShowRestoreBanner,
    renderBanner,
    resetPageState,
    trixTargets,
    init,
} from '../../resources/js/admin-autosave.js';

const SCOPE = 't7:a3';
const PATH = '/admin/forms/annual-survey/edit';

function mount(html, { scope = SCOPE, i18n = true } = {}) {
    const attrs = [
        'data-autosave-root',
        `data-autosave-scope="${scope}"`,
    ];
    if (i18n) {
        attrs.push('data-autosave-i18n-message="Unsaved changes — :count field(s) restorable."');
        attrs.push('data-autosave-i18n-restore="Restore it"');
        attrs.push('data-autosave-i18n-discard="Throw away"');
        attrs.push('data-autosave-i18n-attachments="Attachments are not saved."');
    }
    document.body.innerHTML = `<main ${attrs.join(' ')}>${html}</main>`;
    return document.querySelector('[data-autosave-root]');
}

/** Wrap markup in a Livewire component root the way a rendered page does. */
function livewire(name, inner, id = 'lw-' + name) {
    const snapshot = JSON.stringify({ data: {}, memo: { id, name } })
        .replace(/"/g, '&quot;');
    return `<div wire:id="${id}" wire:snapshot="${snapshot}">${inner}</div>`;
}

/**
 * Same, but with public properties in the snapshot — which is how Livewire 3
 * actually renders a component, and where the record discriminator comes from.
 */
function livewireWithData(name, data, inner, id = 'lw-' + name) {
    const snapshot = JSON.stringify({ data, memo: { id, name } })
        .replace(/"/g, '&quot;');
    return `<div wire:id="${id}" wire:snapshot="${snapshot}">${inner}</div>`;
}

/** Rewrite a live component's snapshot the way a Livewire morph does. */
function morphSnapshot(root, data, name) {
    const node = root.querySelector('[wire\\:id]');
    node.setAttribute('wire:snapshot', JSON.stringify({
        data,
        memo: { id: node.getAttribute('wire:id'), name },
    }));
    return node;
}

/** The five-Trix / repeater shape of /admin/forms/{form}/edit, trimmed. */
function formBuilderMarkup() {
    return livewire('admin.forms.form-builder', `
        <input type="text" wire:model="meta.title_en" value="">
        <input type="text" wire:model="meta.title_ne" value="">
        <textarea wire:model="meta.success_message_en"></textarea>
        <div wire:ignore>
            <input id="form-description-en" type="hidden" value="">
            <trix-editor input="form-description-en"></trix-editor>
        </div>
        <div wire:ignore>
            <input id="form-description-ne" type="hidden" value="">
            <trix-editor input="form-description-ne"></trix-editor>
        </div>
        <select wire:model="meta.member_match_field_id">
            <option value=""></option>
            <option value="9">Phone</option>
        </select>
        <input type="file" name="bannerUpload">
    `);
}

/** Trix is not loaded in jsdom; stand in the tiny slice of API we drive. */
function stubTrix(root) {
    root.querySelectorAll('trix-editor').forEach((editor) => {
        const input = root.querySelector('#' + editor.getAttribute('input'));
        editor.editor = {
            loadHTML: vi.fn((html) => { input.value = html; }),
        };
    });
}

beforeEach(() => {
    localStorage.clear();
    sessionStorage.clear();
    document.body.innerHTML = '';
    window.history.replaceState({}, '', PATH);
    resetPageState();
    vi.restoreAllMocks();
});

// ---------------------------------------------------------------------------

describe('storage key scoping (tenant + user)', () => {
    it('puts the scope in the key and namespaces the v2 prefix', () => {
        expect(storageKey(SCOPE, PATH)).toBe(`${STORAGE_PREFIX}t7%3Aa3:${PATH}`);
        expect(storageKey(SCOPE, PATH)).not.toBe(storageKey('t7:a4', PATH));
    });

    it('reads the scope off the root, defaulting to "anon"', () => {
        expect(scopeOf(mount('<input wire:model="a">'))).toBe(SCOPE);
        expect(scopeOf(mount('<input wire:model="a">', { scope: '   ' }))).toBe('anon');
    });

    it('never hands one admin the draft another admin wrote on the same path', () => {
        writeEntry('t7:a3', PATH, { 'page|scalar:meta.title_en': { kind: 'scalar', value: 'admin A draft' } });

        expect(readEntry('t7:a3', PATH)).not.toBeNull();
        expect(readEntry('t7:a4', PATH)).toBeNull();
    });

    it('orphans legacy v1 entries instead of mis-attributing them', () => {
        localStorage.setItem('fewaoms:autosave:v1:' + PATH, JSON.stringify({ savedAt: Date.now(), fields: { x: 1 } }));

        expect(readEntry(SCOPE, PATH)).toBeNull();
        gcSweep(SCOPE);
        expect(localStorage.getItem('fewaoms:autosave:v1:' + PATH)).toBeNull();
    });

    // The v3 storeKey carries a record discriminator that a v2 entry cannot
    // have, so a surviving v2 draft would report every field as permanently
    // "out of reach" and hang a phantom skipped-count on the banner. Orphan and
    // prune it exactly as v1 was.
    it('is on v3, and orphans + prunes BOTH earlier schema versions', () => {
        expect(STORAGE_VERSION).toBe('v3');
        expect(STORAGE_PREFIX).toBe('fewaoms:autosave:v3:');

        const stale = JSON.stringify({ savedAt: Date.now(), scope: SCOPE, fields: { x: 1 } });
        localStorage.setItem('fewaoms:autosave:v1:' + PATH, stale);
        localStorage.setItem('fewaoms:autosave:v2:t7%3Aa3:' + PATH, stale);

        expect(readEntry(SCOPE, PATH)).toBeNull();
        expect(gcSweep(SCOPE)).toBe(2);
        expect(localStorage.getItem('fewaoms:autosave:v2:t7%3Aa3:' + PATH)).toBeNull();
    });
});

// ---------------------------------------------------------------------------

describe('page identity includes the query string', () => {
    it('canonicalises the query so param order and cleared filters do not fork the key', () => {
        expect(normalizedSearch('?group=auth&q=save')).toBe('group=auth&q=save');
        // #[Url] writes params in property-update order; same view either way.
        expect(normalizedSearch('?q=save&group=auth')).toBe('group=auth&q=save');
        // Livewire DROPS a param at its initial value, so `?group=` == absent.
        // Without this a cleared filter would strand the draft typed before it.
        expect(normalizedSearch('?group=')).toBe('');
        expect(normalizedSearch('')).toBe('');
        expect(normalizedSearch('?')).toBe('');
    });

    it('folds the query into the storage key', () => {
        window.history.replaceState({}, '', '/admin/i18n/terminology?group=auth');
        expect(locationKey()).toBe('/admin/i18n/terminology?group=auth');

        window.history.replaceState({}, '', '/admin/i18n/terminology');
        expect(locationKey()).toBe('/admin/i18n/terminology');
    });

    // TerminologyManager binds #[Url(as:'group')] and indexes inputs BY ROW
    // POSITION (values.{i}.{locale}), so `values.0.en` is a different translation
    // key per group. Under the old path-only key the two shared one draft.
    it('keeps two query states of one path from sharing a draft', () => {
        const markup = () => livewire('admin.i18n.terminology-manager',
            '<input type="text" wire:model="values.0.en" value="">');

        window.history.replaceState({}, '', '/admin/i18n/terminology?group=auth');
        const authRoot = mount(markup());
        authRoot.querySelector('input').value = 'Log in';
        captureNow(authRoot);

        window.history.replaceState({}, '', '/admin/i18n/terminology?group=validation');
        const validationRoot = mount(markup());
        const entry = readEntry(SCOPE, locationKey());

        expect(entry).toBeNull();
        expect(renderBanner(validationRoot)).toBeNull();
    });
});

// ---------------------------------------------------------------------------

describe('record discriminator (the inline-edit wrong-write)', () => {
    it('pins the key to the id-shaped prop, whatever it is called', () => {
        expect(recordDiscriminator({ editingId: 5 })).toBe('@editingId=5');
        expect(recordDiscriminator({ editingContactId: 12 })).toBe('@editingContactId=12');
        expect(recordDiscriminator({ editingFieldId: 3 })).toBe('@editingFieldId=3');
        expect(recordDiscriminator({ selectedCampaignId: 8 })).toBe('@selectedCampaignId=8');
        // Cms/MenuBuilder types editingId as ?string.
        expect(recordDiscriminator({ editingId: 'node-7' })).toBe('@editingId=node-7');
    });

    it('emits NOTHING in create mode, so Add forms behave exactly as before', () => {
        expect(recordDiscriminator({ editingId: null })).toBe('');
        expect(recordDiscriminator({ editingId: '' })).toBe('');
        // Medicines/DefinitionTable.php:149 uses 0, not null, for its add form.
        expect(recordDiscriminator({ editingId: 0 })).toBe('');
        expect(recordDiscriminator({})).toBe('');
    });

    it('ignores confirmDeleteId, which would strand the draft on a delete dialog', () => {
        expect(recordDiscriminator({ confirmDeleteId: 9 })).toBe('');
    });

    it('is order-independent and separator-safe', () => {
        expect(recordDiscriminator({ editingId: 2, activeTab: 'districts' }))
            .toBe(recordDiscriminator({ activeTab: 'districts', editingId: 2 }));
        // `|` and `:` delimit the storeKey; a raw value must never leak one in.
        expect(recordDiscriminator({ editingId: 'a|b:c' })).toBe('@editingId=a_b_c');
    });

    it('unwraps a Livewire array tuple to reach form.id', () => {
        expect(unwrapLivewireValue([{ id: 4 }, { s: 'arr' }])).toEqual({ id: 4 });
        expect(unwrapLivewireValue('plain')).toBe('plain');
        expect(recordDiscriminator({ form: [{ id: 4, label_en: 'x' }, { s: 'arr' }] }))
            .toBe('@form.id=4');
        // Create mode: AvailabilityFieldsPage.php:22-32 seeds 'id' => null.
        expect(recordDiscriminator({ form: [{ id: null, label_en: '' }, { s: 'arr' }] })).toBe('');
    });

    // Livewire morphs a component IN PLACE: the wire:id element survives while
    // its wire:snapshot is rewritten. A permanent per-node memo would keep
    // serving the previous record's id and file every later keystroke under the
    // wrong record — worse than having no discriminator at all.
    it('re-reads the snapshot after a morph instead of caching the old record', () => {
        const root = mount(livewireWithData('admin.notes.note-page', { editingId: 1 },
            '<input type="text" wire:model="editingTitle" value="note one">'));

        const firstKey = Object.keys(collectFields(root))[0];
        expect(firstKey).toContain('@editingId=1');

        morphSnapshot(root, { editingId: 2 }, 'admin.notes.note-page');
        const secondKey = Object.keys(collectFields(root))[0];

        expect(secondKey).toContain('@editingId=2');
        expect(secondKey).not.toBe(firstKey);
    });

    // Availability/AvailabilityFieldsPage is the one page with a genuine
    // wholesale-overwrite path: its form is NOT gated by any @if, so it is
    // present at first plan, so lateKeySet() returns null and `emptyOnly` never
    // engages. Only the discriminator stands between this and record B being
    // saved with record A's content.
    it('refuses to offer field A\'s abandoned draft on field B (ungated form)', () => {
        const fieldsPage = (id, label, type) => livewireWithData(
            'admin.availability.availability-fields-page',
            { networkId: 3, form: [{ id, label_en: label, type }, { s: 'arr' }] },
            `<form>
                <input type="text" wire:model="form.label_en" value="${label}">
                <input type="text" wire:model="form.type" value="${type}">
            </form>`
        );

        // Admin edits field A, types, then abandons — no redirect, so the draft
        // is never cleared.
        const editingA = mount(fieldsPage(41, 'Pharmacy name', 'text'));
        editingA.querySelector('[wire\\:model="form.label_en"]').value = 'Pharmacy NAME v2';
        captureNow(editingA);

        // Next day: reload, then click Edit on a DIFFERENT field, B.
        const editingB = mount(fieldsPage(42, 'Contact number', 'number'));
        const plan = planRestore(editingB, readEntry(SCOPE, locationKey()).fields);

        expect(plan.count).toBe(0);
        restoreFields(editingB, readEntry(SCOPE, locationKey()).fields);
        expect(editingB.querySelector('[wire\\:model="form.label_en"]').value)
            .toBe('Contact number');
    });

    it('still offers the draft back on the SAME record', () => {
        const fieldsPage = (id, label) => livewireWithData(
            'admin.availability.availability-fields-page',
            { networkId: 3, form: [{ id, label_en: label }, { s: 'arr' }] },
            `<form><input type="text" wire:model="form.label_en" value="${label}"></form>`
        );

        const editing = mount(fieldsPage(41, 'Pharmacy name'));
        editing.querySelector('input').value = 'Pharmacy NAME v2';
        captureNow(editing);

        const reopened = mount(fieldsPage(41, ''));
        const plan = planRestore(reopened, readEntry(SCOPE, locationKey()).fields);

        expect(plan.count).toBe(1);
        restoreFields(reopened, readEntry(SCOPE, locationKey()).fields);
        expect(reopened.querySelector('input').value).toBe('Pharmacy NAME v2');
    });

    // Settings/LocationSettings reuses ONE editingId + editingNameEn/Ne pair
    // across four tabs, so province #3 and district #3 collide on id alone.
    // $activeTab is a plain prop, so the query string cannot separate them.
    it('separates the same id on different tabs', () => {
        const tabbed = (tab, value) => livewireWithData(
            'admin.settings.location-settings',
            { activeTab: tab, editingId: 3 },
            `<form><input type="text" wire:model="editingNameNe" value="${value}"></form>`
        );

        const provinces = mount(tabbed('provinces', ''));
        provinces.querySelector('input').value = 'बागमती';
        captureNow(provinces);

        const districts = mount(tabbed('districts', ''));
        expect(planRestore(districts, readEntry(SCOPE, locationKey()).fields).count).toBe(0);
    });

    // TerminologyManager pages 50 rows at a time through a plain (non-#[Url])
    // $page, so `values.0.en` means a different translation key per page.
    it('separates positional keys across a non-URL page property', () => {
        const grid = (page) => livewireWithData('admin.i18n.terminology-manager',
            { group: 'auth', page },
            '<input type="text" wire:model="values.0.en" value="">');

        const first = mount(grid(0));
        first.querySelector('input').value = 'Log in';
        captureNow(first);

        const second = mount(grid(1));
        expect(planRestore(second, readEntry(SCOPE, locationKey()).fields).count).toBe(0);
    });

    // Regression guard: isListContext tests a $-anchored name shape, so it must
    // read the BASE name. Matching the full identity would stop recognising a
    // table the instant its inline edit form opened, and every filter binding on
    // it would start being captured as a real field.
    it('still recognises a list component once a record is being edited', () => {
        // The fixture has to isolate the NAME-SHAPE branch of isListContext.
        // A `wire:model.live` binding outside a <form> trips the second signal on
        // its own, so it would answer "list" even with the name test broken —
        // the assertion would pass either way and prove nothing. Wrapping it in a
        // <form> with a plain (non-live) binding leaves the $-anchored name test
        // as the ONLY thing that can classify this as a list.
        const root = mount(livewireWithData('admin.forms.forms-table', { editingId: 5 },
            '<form><input type="text" wire:model="status" value="draft"></form>'));
        const el = root.querySelector('input');

        expect(componentBaseName(root.querySelector('[wire\\:id]'))).toBe('admin.forms.forms-table');
        expect(componentScopeFor(el)).toBe('admin.forms.forms-table@editingId=5');

        expect(isListContext(el)).toBe(true);
        expect(isFilterKey('status', el)).toBe(true);
        // Reverted to componentIdentity, the name test fails against
        // "…forms-table@editingId=5", the element is no longer a list context,
        // and this table's `status` filter starts being captured as a real field.
        expect(collectFields(root)).toEqual({});
    });
});

// ---------------------------------------------------------------------------

describe('emptyOnly must not treat an unchecked box as blank', () => {
    it('isOccupied says a bool is always occupied, unlike isEmptyValue', () => {
        expect(isEmptyValue(false)).toBe(true);
        expect(isOccupied({ kind: 'bool' }, false)).toBe(true);
        expect(isOccupied({ kind: 'scalar' }, '')).toBe(false);
        expect(isOccupied({ kind: 'checkboxgroup' }, [])).toBe(false);
        expect(isOccupied({ kind: 'radio' }, null)).toBe(false);
    });

    // A checkbox has no blank state: unchecked is a decision the server
    // rendered, not an empty box waiting to be filled. Under the old
    // !isEmptyValue() test every bool sailed past emptyOnly, so row A's
    // `is_active: true` landed on row B's freshly-opened edit form.
    it('does not push a drafted checkbox onto a late-appearing edit form', () => {
        const withBox = (checked) => livewire('admin.ad-banner.manager-page', `
            <input type="text" wire:model="meta.title_en" value="Banner">
            <div id="panel">
                <input type="checkbox" wire:model="form.is_active"${checked ? ' checked' : ''}>
            </div>
        `);

        const drafted = mount(withBox(true));
        captureNow(drafted);
        expect(readEntry(SCOPE, locationKey())
            .fields['admin.ad-banner.manager-page|bool:form.is_active'].value).toBe(true);

        // Reload with the panel closed, so its field counts as "late".
        const fresh = mount(livewire('admin.ad-banner.manager-page',
            '<input type="text" wire:model="meta.title_en" value="Banner">'));
        renderBanner(fresh);

        // Admin opens the panel for a DIFFERENT row: the box is unchecked.
        const panel = document.createElement('div');
        panel.id = 'panel';
        panel.innerHTML = '<input type="checkbox" wire:model="form.is_active">';
        fresh.querySelector('[wire\\:id]').appendChild(panel);

        expect(renderBanner(fresh)).toBeNull();
        expect(fresh.querySelector('input[type="checkbox"]').checked).toBe(false);
    });
});

// ---------------------------------------------------------------------------

describe('confidential-field exclusion policy', () => {
    it.each([
        'citizenship_no',
        'member.citizenshipNumber',
        'form.document_number',
        'applicant.id_number',
        'pan',
        'company.pan_number',
        'payment.card_number',
        'cvv',
        'settings.api_key',
        'integration.apiKey',
        'client_secret',
        'auth.token',
        'otp',
        'user.password_confirmation',
        'passport_no',
        'bank_account_number',
        'nationalId',
    ])('blocks %s', (key) => {
        expect(isConfidentialKey(key)).toBe(true);
    });

    it.each([
        'meta.title_en',
        'meta.description_ne',
        'field.label_en',
        'member.full_name',
        'contact.phone',
        'contact.email',
        'meta.notify_emails_text',
        'field.help_en',
        'meta.max_submissions',
        'address.district_id',
    ])('keeps ordinary field %s', (key) => {
        expect(isConfidentialKey(key)).toBe(false);
    });

    // Defence in depth: the Blade side marks the secret inputs it knows about
    // with data-skip-autosave, but that only covers the fields someone
    // remembered. These needles have to survive a new settings field being
    // added later by someone who never heard of this module.
    it.each([
        'integration.credential',
        'google.credentials_json',
        'settings.webhook_url',
        'slack.webhookUrl',
        'security.password_salt',
        'auth.salt',
        'esewa.signature',
        'gateway.signatureKey',
        'gateway.hmac',
        'aws.access_key',
        'jwt.signing_key',
    ])('blocks newly-added secret-ish field %s', (key) => {
        expect(isConfidentialKey(key)).toBe(true);
    });

    // The certificate designer binds templateForm.footer.signatures.*.label_ne
    // (certificate-designer-form.blade.php:226-240) — a visible label like
    // "Chairperson". A bare `signature` SUBSTRING would have silently killed
    // autosave there; the singular token leaves the plural collection alone.
    it('does not over-match the certificate designer signature LABELS', () => {
        expect(isConfidentialKey('templateForm.footer.signatures.left.label_ne')).toBe(false);
        expect(isConfidentialKey('templateForm.footer.signatures.center.label_en')).toBe(false);
        // …while the singular, secret sense is still blocked.
        expect(isConfidentialKey('payment.signature')).toBe(true);
    });

    it('does not let `salt` leak into ordinary words', () => {
        expect(isConfidentialKey('incident.assault_count')).toBe(false);
        expect(isConfidentialKey('user.password_salt')).toBe(true);
    });

    it('never captures a confidential-looking field even when it is a plain text input', () => {
        const root = mount(livewire('admin.members.member-form', `
            <input type="text" wire:model="form.full_name" value="Rita">
            <input type="text" wire:model="form.citizenship_number" value="12-34-56">
            <input type="text" wire:model="form.phone" value="9800000000">
        `));

        const keys = Object.keys(collectFields(root));
        expect(keys.some((k) => k.endsWith('form.full_name'))).toBe(true);
        expect(keys.some((k) => k.endsWith('form.phone'))).toBe(true);
        expect(keys.some((k) => k.includes('citizenship'))).toBe(false);
    });

    /**
     * The four credential fields marked data-skip-autosave in c3f68fd2.
     *
     * None of them is caught by isConfidentialKey: `config`, `smtpUsername`,
     * `imapUsername` and `username` contain no denylisted needle, so the
     * attribute is currently the ONLY thing keeping them out of localStorage.
     * `config` is the sharpest case — it is a textarea holding the live eSewa
     * ePay V2 HMAC signing key plus merchant_code, pre-populated from the
     * database on mount, so it leaked with nobody typing anything.
     *
     * Asserted as BEHAVIOUR ("these keys never reach storage") rather than
     * against the attribute, so this stays valid if the mechanism later moves
     * into the denylist instead.
     *
     * NOTE the coverage boundary: this pins the module's half of the contract.
     * It cannot detect a Blade refactor that drops the attribute, because the
     * four templates live on another branch — that guard has to sit with the
     * files it protects. Called out in the report.
     */
    it('never stores gateway or SMTP credentials marked data-skip-autosave', () => {
        const root = mount(`
            ${livewire('admin.payments.payment-method-form', `
                <textarea rows="4" wire:model.defer="config" data-skip-autosave>{"secret":"8gBm/:&amp;EnhH.1/q","merchant_code":"EPAYTEST"}</textarea>
                <input type="text" wire:model="label_en" value="eSewa">
            `, 'lw-pay')}
            ${livewire('admin.mailbox.mailbox-settings', `
                <input type="text" wire:model="smtpUsername" data-skip-autosave value="ops@ncda.org.np">
                <input type="text" wire:model="imapUsername" data-skip-autosave value="ops@ncda.org.np">
            `, 'lw-mailbox')}
            ${livewire('admin.settings.mail-settings-form', `
                <input type="text" wire:model="username" autocomplete="off" data-skip-autosave value="smtp-user">
            `, 'lw-mail')}
        `);

        // Capture the way a real page does — no typing required, the values are
        // already in the DOM from the server render.
        const stored = JSON.stringify(captureNow(root));

        ['config', 'smtpUsername', 'imapUsername', 'username'].forEach((key) => {
            expect(Object.keys(collectFields(root)).some((k) => k.endsWith(':' + key))).toBe(false);
            expect(stored).not.toContain(`:${key}"`);
        });

        // The secret material itself must be absent, however it was keyed.
        expect(stored).not.toContain('8gBm');
        expect(stored).not.toContain('EPAYTEST');
        expect(stored).not.toContain('ops@ncda.org.np');
        expect(stored).not.toContain('smtp-user');

        // …while the ordinary field on the same form still autosaves.
        expect(stored).toContain('eSewa');
    });

    it('honours data-skip-autosave on the field and on any ancestor', () => {
        const root = mount(livewire('x', `
            <input type="text" wire:model="a" value="1" data-skip-autosave>
            <div data-skip-autosave><input type="text" wire:model="b" value="2"></div>
            <input type="text" wire:model="c" value="3">
        `));

        const keys = Object.keys(collectFields(root));
        expect(keys.filter((k) => k.endsWith(':a'))).toHaveLength(0);
        expect(keys.filter((k) => k.endsWith(':b'))).toHaveLength(0);
        expect(keys.filter((k) => k.endsWith(':c'))).toHaveLength(1);
    });

    it('blocks payment/credential autocomplete hints regardless of the key name', () => {
        const root = mount(livewire('x', `
            <input type="text" wire:model="checkout.number" autocomplete="cc-number" value="4111">
            <input type="text" wire:model="checkout.code" autocomplete="one-time-code" value="123456">
            <input type="text" wire:model="checkout.note" value="ok">
        `));

        const keys = Object.keys(collectFields(root));
        expect(keys).toHaveLength(1);
        expect(keys[0]).toContain('checkout.note');
    });

    it('excludes password/file/hidden inputs (pre-existing rule, still enforced)', () => {
        const root = mount(livewire('x', `
            <input type="password" wire:model="pw" value="hunter2">
            <input type="file" wire:model="doc">
            <input type="hidden" wire:model="csrf" value="tok">
            <input type="text" wire:model="ok" value="v">
        `));

        expect(Object.keys(collectFields(root))).toHaveLength(1);
    });
});

// ---------------------------------------------------------------------------

describe('filter / pagination keys are never captured', () => {
    it.each(['search', 'q', 'perPage', 'per_page', 'page'])(
        'treats %s as a filter binding on any page',
        (key) => { expect(isFilterKey(key)).toBe(true); }
    );

    it.each(['meta.status', 'field.searchable', 'form.page_title', 'meta.title_en'])(
        'does NOT treat %s as a filter binding',
        (key) => { expect(isFilterKey(key)).toBe(false); }
    );

    // Regression: blocking these outright made Restore silently revert a status
    // the admin had just changed on saving-scheme-form / sub-org-form /
    // ticket-detail, and wiped sortOrder on legal-category-form.
    it.each(['status', 'filterStatus', 'filters.status', 'sortBy', 'sort', 'direction', 'orderBy'])(
        'treats %s as a filter ONLY in a list context',
        (key) => {
            expect(isFilterKey(key)).toBe(false);
            const listRoot = mount(livewire('admin.forms.forms-table',
                `<input type="text" wire:model.live="${key}" value="x">`));
            expect(isFilterKey(key, listRoot.querySelector('input'))).toBe(true);
        }
    );

    it('keeps a real `status` binding on an edit form', () => {
        const root = mount(livewire('admin.saving-schemes.saving-scheme-form', `
            <form>
                <input type="text" wire:model="name" value="Gold">
                <select wire:model="status"><option value="inactive" selected>inactive</option></select>
            </form>
        `));

        const keys = Object.keys(collectFields(root));
        expect(keys.some((k) => k.endsWith(':status'))).toBe(true);
    });

    it('keeps sortOrder (a real numeric field) while still blocking sortBy/sortDir', () => {
        expect(isFilterKey('sortOrder')).toBe(false);
        expect(isFilterKey('sort_order')).toBe(false);
        const listRoot = mount(livewire('admin.legal.legal-category-table', `
            <input type="number" wire:model.live="sortOrder" value="3">
            <input type="text" wire:model.live="sortBy" value="name">
        `));
        const [sortOrderEl, sortByEl] = listRoot.querySelectorAll('input');
        expect(isFilterKey('sortOrder', sortOrderEl)).toBe(false);
        expect(isFilterKey('sortBy', sortByEl)).toBe(true);
    });

    it('treats a wire:model.live control outside a <form> as a filter even off a *-table component', () => {
        const root = mount(livewire('admin.reports.dashboard', '<input type="text" wire:model.live="status" value="open">'));
        expect(isListContext(root.querySelector('input'))).toBe(true);

        const formRoot = mount(livewire('admin.reports.dashboard', '<form><input type="text" wire:model.live="status" value="open"></form>'));
        expect(isListContext(formRoot.querySelector('input'))).toBe(false);
    });

    it('produces no draft at all for a pure list/table page', () => {
        const root = mount(livewire('admin.forms.forms-table', `
            <input type="search" wire:model.live.debounce.300ms="search" value="annual">
            <select wire:model.live="status"><option value="draft" selected>draft</option></select>
            <select wire:model.live="perPage"><option value="25" selected>25</option></select>
        `));

        expect(collectFields(root)).toEqual({});
        expect(captureNow(root)).toBeNull();
        expect(localStorage.getItem(storageKey(SCOPE, PATH))).toBeNull();
    });
});

// ---------------------------------------------------------------------------

describe('Livewire component namespacing', () => {
    it('resolves the escaped [wire\\:id] selector in this DOM implementation', () => {
        mount(livewire('admin.forms.form-builder', '<input wire:model="meta.title_en">'));
        expect(document.querySelectorAll('[wire\\:id]')).toHaveLength(1);
    });

    it('prefixes keys with the stable component NAME, not the per-request wire:id', () => {
        const root = mount(livewire('admin.forms.form-builder', '<input type="text" wire:model="meta.title_en" value="x">', 'lw-abc'));
        const keyA = Object.keys(collectFields(root))[0];

        // Same page re-rendered: Livewire hands out a brand-new wire:id.
        const root2 = mount(livewire('admin.forms.form-builder', '<input type="text" wire:model="meta.title_en" value="x">', 'lw-zzz'));
        const keyB = Object.keys(collectFields(root2))[0];

        expect(keyA).toBe(keyB);
        expect(keyA.startsWith('admin.forms.form-builder|')).toBe(true);
    });

    it('keeps a nested child in its own namespace so it cannot collide with the parent', () => {
        const root = mount(livewire('admin.forms.form-builder', `
            <input type="text" wire:model="label" value="parent">
            ${livewire('admin.shared.combobox', '<div data-combobox="x"><input type="text" wire:model="label" value="child"></div>', 'lw-cb')}
        `));

        const parentInput = root.querySelector('input[wire\\:model="label"]');
        const childInput = root.querySelectorAll('input[wire\\:model="label"]')[1];

        expect(componentScopeFor(parentInput)).toBe('admin.forms.form-builder');
        expect(componentScopeFor(childInput)).toBe('admin.forms.form-builder>admin.shared.combobox');
    });

    it('never captures a combobox search box or its inline create input', () => {
        const root = mount(livewire('admin.forms.form-builder', `
            <input type="text" wire:model="meta.title_en" value="Survey">
            ${livewire('admin.shared.combobox', `
                <div data-combobox="meta.company_id">
                    <input type="text" wire:model.live.debounce.300ms="search" value="acme" data-combobox-search>
                    <input type="text" wire:model="newLabel" value="Acme Pvt" data-combobox-new-label>
                </div>
            `, 'lw-cb')}
        `));

        const keys = Object.keys(collectFields(root));
        expect(keys).toEqual(['admin.forms.form-builder|scalar:meta.title_en']);
    });

    it('marks a nested transient prop excluded even without the combobox marker', () => {
        const root = mount(livewire('parent', livewire('child', '<input type="text" wire:model="search" value="x">', 'lw-c')));
        expect(isExcluded(root.querySelector('input'), root)).toBe(true);
    });
});

// ---------------------------------------------------------------------------

describe('Trix rich-text capture + restore (the Forms builder blind spot)', () => {
    it('pairs each <trix-editor> with its hidden backing input', () => {
        const root = mount(formBuilderMarkup());
        const targets = trixTargets(root);

        expect(targets.map((t) => t.storeKey)).toEqual([
            'admin.forms.form-builder|trix:form-description-en',
            'admin.forms.form-builder|trix:form-description-ne',
        ]);
    });

    it('captures Trix HTML that v1 dropped on the floor', () => {
        const root = mount(formBuilderMarkup());
        stubTrix(root);
        root.querySelector('#form-description-en').value = '<div>Hello <strong>world</strong></div>';

        const fields = captureNow(root);

        expect(fields['admin.forms.form-builder|trix:form-description-en']).toEqual({
            kind: 'trix',
            value: '<div>Hello <strong>world</strong></div>',
        });
    });

    it('restores into BOTH the backing input and the visible editor, and notifies Livewire', () => {
        const root = mount(formBuilderMarkup());
        stubTrix(root);
        const editor = root.querySelector('trix-editor[input="form-description-en"]');
        const input = root.querySelector('#form-description-en');

        const seen = [];
        editor.addEventListener('trix-change', () => seen.push('trix-change'));
        input.addEventListener('change', () => seen.push('change'));

        applyTrixValue(editor, input, '<div>restored</div>');

        expect(input.value).toBe('<div>restored</div>');
        expect(editor.editor.loadHTML).toHaveBeenCalledWith('<div>restored</div>');
        expect(seen).toContain('trix-change');
        expect(seen).toContain('change');
    });

    it('still writes the backing input when Trix itself never loaded', () => {
        const root = mount(formBuilderMarkup());
        const editor = root.querySelector('trix-editor[input="form-description-en"]');
        const input = root.querySelector('#form-description-en');

        applyTrixValue(editor, input, '<div>no trix</div>');

        expect(input.value).toBe('<div>no trix</div>');
    });

    it('round-trips a whole form-builder draft through localStorage', () => {
        const root = mount(formBuilderMarkup());
        stubTrix(root);
        root.querySelector('[wire\\:model="meta.title_en"]').value = 'Annual survey';
        root.querySelector('#form-description-en').value = '<div>Body EN</div>';
        captureNow(root);

        // Simulate the reload: same markup, empty values.
        const fresh = mount(formBuilderMarkup());
        stubTrix(fresh);
        const entry = readEntry(SCOPE, PATH);
        const applied = restoreFields(fresh, entry.fields);

        expect(applied).toBe(2);
        expect(fresh.querySelector('[wire\\:model="meta.title_en"]').value).toBe('Annual survey');
        expect(fresh.querySelector('#form-description-en').value).toBe('<div>Body EN</div>');
    });
});

// ---------------------------------------------------------------------------

describe('indexed / repeater rows: match or skip, never mis-assign', () => {
    const rows = (values) => livewire('admin.forms.form-builder', values.map((v, i) => `
        <input type="text" wire:model="field.options_json.${i}.value" value="${v[0]}">
        <input type="text" wire:model="field.options_json.${i}.label_en" value="${v[1]}">
    `).join(''));

    it('restores an indexed group when the row set is identical', () => {
        const root = mount(rows([['a', 'Alpha'], ['b', 'Bravo']]));
        captureNow(root);

        const fresh = mount(rows([['', ''], ['', '']]));
        const plan = planRestore(fresh, readEntry(SCOPE, PATH).fields);

        expect(plan.count).toBe(4);
        expect(plan.rowMismatch).toBe(0);

        restoreFields(fresh, readEntry(SCOPE, PATH).fields);
        expect(fresh.querySelector('[wire\\:model="field.options_json.1.label_en"]').value).toBe('Bravo');
    });

    it('SKIPS the whole group when a row was added or removed since the draft', () => {
        const root = mount(rows([['a', 'Alpha'], ['b', 'Bravo']]));
        captureNow(root);

        // Reload with only ONE row — index 1 is gone, so index 0 must NOT be
        // rewritten from a snapshot whose row layout no longer holds.
        const fresh = mount(rows([['zzz', 'Zulu']]));
        const plan = planRestore(fresh, readEntry(SCOPE, PATH).fields);

        expect(plan.count).toBe(0);
        expect(plan.rowMismatch).toBeGreaterThan(0);

        restoreFields(fresh, readEntry(SCOPE, PATH).fields);
        expect(fresh.querySelector('[wire\\:model="field.options_json.0.value"]').value).toBe('zzz');
    });

    it('leaves non-indexed fields restorable even when an indexed group is skipped', () => {
        const root = mount(livewire('admin.forms.form-builder', `
            <input type="text" wire:model="field.label_en" value="Colour">
            <input type="text" wire:model="field.options_json.0.value" value="red">
            <input type="text" wire:model="field.options_json.1.value" value="blue">
        `));
        captureNow(root);

        const fresh = mount(livewire('admin.forms.form-builder', `
            <input type="text" wire:model="field.label_en" value="">
            <input type="text" wire:model="field.options_json.0.value" value="">
        `));
        const plan = planRestore(fresh, readEntry(SCOPE, PATH).fields);

        expect(plan.count).toBe(1);
        expect(plan.restorable[0].storeKey).toContain('field.label_en');
    });
});

// ---------------------------------------------------------------------------

describe('capture MERGES instead of replacing', () => {
    it('keeps fields that left the DOM (closed modal / inactive tab)', () => {
        const withModal = mount(livewire('admin.forms.form-builder', `
            <input type="text" wire:model="meta.title_en" value="Survey">
            <input type="text" wire:model="field.label_en" value="Full name">
        `));
        captureNow(withModal);

        // Modal closed: field.* is no longer rendered at all.
        const withoutModal = mount(livewire('admin.forms.form-builder', `
            <input type="text" wire:model="meta.title_en" value="Survey 2026">
        `));
        captureNow(withoutModal);

        const fields = readEntry(SCOPE, PATH).fields;
        expect(fields['admin.forms.form-builder|scalar:meta.title_en'].value).toBe('Survey 2026');
        expect(fields['admin.forms.form-builder|scalar:field.label_en'].value).toBe('Full name');
    });

    it('still overwrites a field that IS on screen and was cleared', () => {
        const root = mount(livewire('x', '<input type="text" wire:model="a" value="one">'));
        captureNow(root);
        root.querySelector('input').value = '';
        captureNow(root);

        expect(readEntry(SCOPE, PATH).fields['x|scalar:a'].value).toBe('');
    });
});

// ---------------------------------------------------------------------------

describe('restore is offered only for fields that are actually present', () => {
    it('does not count fields missing from the DOM', () => {
        const root = mount(livewire('x', `
            <input type="text" wire:model="a" value="A">
            <input type="text" wire:model="b" value="B">
        `));
        captureNow(root);

        const fresh = mount(livewire('x', '<input type="text" wire:model="a" value="">'));
        const plan = planRestore(fresh, readEntry(SCOPE, PATH).fields);

        expect(plan.count).toBe(1);
        expect(plan.missing).toBe(1);
    });

    it('does not count fields whose value already matches the DOM', () => {
        const root = mount(livewire('x', '<input type="text" wire:model="a" value="A">'));
        captureNow(root);

        const plan = planRestore(root, readEntry(SCOPE, PATH).fields);
        expect(plan.count).toBe(0);
        expect(plan.unchanged).toBe(1);
    });
});

// ---------------------------------------------------------------------------

describe('banner', () => {
    it('is not shown when Restore would be a no-op', () => {
        const root = mount(livewire('x', '<input type="text" wire:model="a" value="A">'));
        captureNow(root);

        expect(maybeShowRestoreBanner(root, true)).toBeNull();
        expect(root.querySelector('[data-autosave-banner]')).toBeNull();
    });

    it('states how many fields can be restored and uses the injected translations', () => {
        const root = mount(livewire('x', `
            <input type="text" wire:model="a" value="A">
            <input type="text" wire:model="b" value="B">
        `));
        captureNow(root);

        const fresh = mount(livewire('x', `
            <input type="text" wire:model="a" value="">
            <input type="text" wire:model="b" value="">
        `));
        const banner = maybeShowRestoreBanner(fresh, true);

        expect(banner).not.toBeNull();
        expect(banner.getAttribute('data-autosave-count')).toBe('2');
        expect(banner.querySelector('[data-autosave-message]').textContent)
            .toBe('Unsaved changes — 2 field(s) restorable.');
        expect(banner.querySelector('[data-autosave-restore]').textContent).toBe('Restore it');
        expect(banner.querySelector('[data-autosave-discard]').textContent).toBe('Throw away');
    });

    it('uses tenant-admin design tokens, sharp edges and no dark: variants', () => {
        const root = mount(livewire('x', '<input type="text" wire:model="a" value="A">'));
        captureNow(root);
        const fresh = mount(livewire('x', '<input type="text" wire:model="a" value="">'));
        const banner = maybeShowRestoreBanner(fresh, true);

        const html = banner.outerHTML;
        expect(banner.className).toContain('border-border');
        expect(banner.className).toContain('bg-surface-alt');
        expect(banner.className).toContain('text-text');
        expect(banner.querySelector('[data-autosave-restore]').className).toContain('bg-brand-primary');
        expect(html).not.toMatch(/dark:/);
        expect(html).not.toMatch(/rounded/);
        expect(html).not.toMatch(/#[0-9a-fA-F]{6}/);
    });

    it('warns that attachments are not saved when the page has file inputs', () => {
        const root = mount(formBuilderMarkup());
        stubTrix(root);
        root.querySelector('[wire\\:model="meta.title_en"]').value = 'Survey';
        captureNow(root);

        const fresh = mount(formBuilderMarkup());
        stubTrix(fresh);
        const banner = maybeShowRestoreBanner(fresh, true);

        expect(banner.querySelector('[data-autosave-attachment-note]').textContent)
            .toBe('Attachments are not saved.');
    });

    it('Restore applies the values and Discard drops the draft', () => {
        const root = mount(livewire('x', '<input type="text" wire:model="a" value="A">'));
        captureNow(root);

        const fresh = mount(livewire('x', '<input type="text" wire:model="a" value="">'));
        maybeShowRestoreBanner(fresh, true).querySelector('[data-autosave-restore]').click();
        expect(fresh.querySelector('input').value).toBe('A');

        const again = mount(livewire('x', '<input type="text" wire:model="a" value="">'));
        maybeShowRestoreBanner(again, true).querySelector('[data-autosave-discard]').click();
        expect(readEntry(SCOPE, PATH)).toBeNull();
    });
});

// ---------------------------------------------------------------------------

describe('modal-gated fields become restorable when the dialog opens (re-plan)', () => {
    // The Forms builder gates its whole field editor behind @if ($showFieldModal),
    // so a one-shot plan at DOMContentLoaded strands every keystroke typed into
    // that dialog. Renders here are driven synchronously via renderBanner().
    const withModal = (labelValue) => livewire('admin.forms.form-builder', `
        <input type="text" wire:model="meta.title_en" value="Survey">
        <div id="modal">
            <input type="text" wire:model="field.label_en" value="${labelValue}">
            <input type="text" wire:model="field.help_en" value="">
        </div>
    `);
    const withoutModal = () => livewire('admin.forms.form-builder',
        '<input type="text" wire:model="meta.title_en" value="Survey">');

    function openModal(root, labelValue = '') {
        const holder = document.createElement('div');
        holder.id = 'modal';
        holder.innerHTML = `
            <input type="text" wire:model="field.label_en" value="${labelValue}">
            <input type="text" wire:model="field.help_en" value="">`;
        root.querySelector('[wire\\:id]').appendChild(holder);
    }

    it('captures modal fields, then offers them once the modal reopens', () => {
        const open = mount(withModal('Full name'));
        captureNow(open);
        expect(readEntry(SCOPE, PATH).fields['admin.forms.form-builder|scalar:field.label_en'].value)
            .toBe('Full name');

        // Reload with the modal closed — nothing to offer beyond meta.
        const fresh = mount(withoutModal());
        expect(renderBanner(fresh)).toBeNull();

        // Admin clicks "Add field": Livewire morphs the dialog in.
        openModal(fresh);
        const banner = renderBanner(fresh);

        expect(banner).not.toBeNull();
        expect(banner.getAttribute('data-autosave-count')).toBe('1');

        banner.querySelector('[data-autosave-restore]').click();
        expect(fresh.querySelector('[wire\\:model="field.label_en"]').value).toBe('Full name');
    });

    it('does NOT offer a late field the server already populated (Edit, not Add)', () => {
        const open = mount(withModal('Full name'));
        captureNow(open);

        const fresh = mount(withoutModal());
        renderBanner(fresh);
        // "Edit field" opens the dialog pre-filled from the database.
        openModal(fresh, 'Date of birth');

        expect(renderBanner(fresh)).toBeNull();
        expect(fresh.querySelector('[wire\\:model="field.label_en"]').value).toBe('Date of birth');
    });

    it('removes the banner again when the modal closes and nothing is restorable', () => {
        const open = mount(withModal('Full name'));
        captureNow(open);

        const fresh = mount(withoutModal());
        renderBanner(fresh);
        openModal(fresh);
        expect(renderBanner(fresh)).not.toBeNull();

        fresh.querySelector('#modal').remove();
        expect(renderBanner(fresh)).toBeNull();
        expect(fresh.querySelector('[data-autosave-banner]')).toBeNull();
    });

    it('the banner says how many saved fields are out of reach', () => {
        const open = mount(withModal('Full name'));
        captureNow(open);

        const fresh = mount(livewire('admin.forms.form-builder',
            '<input type="text" wire:model="meta.title_en" value="">'));
        const banner = renderBanner(fresh);

        expect(banner.getAttribute('data-autosave-count')).toBe('1');
        // field.label_en ("Full name") is out of reach; field.help_en was stored
        // EMPTY and must not be counted — an empty draft field recovers nothing.
        expect(banner.getAttribute('data-autosave-skipped')).toBe('1');
        expect(banner.querySelector('[data-autosave-skipped-note]').textContent)
            .toContain('1');
    });

    it('never reports stored-but-empty fields as out of reach', () => {
        const open = mount(livewire('admin.forms.form-builder', `
            <input type="text" wire:model="meta.title_en" value="Survey">
            <div id="modal">
                <input type="text" wire:model="field.label_en" value="">
                <input type="text" wire:model="field.help_en" value="">
            </div>
        `));
        captureNow(open);

        const fresh = mount(livewire('admin.forms.form-builder',
            '<input type="text" wire:model="meta.title_en" value="">'));
        const banner = renderBanner(fresh);

        expect(banner.getAttribute('data-autosave-skipped')).toBe('0');
        expect(banner.querySelector('[data-autosave-skipped-note]')).toBeNull();
    });
});

// ---------------------------------------------------------------------------

describe('repeater drafts survive a row deletion (capture prunes stale indices)', () => {
    const rows = (values) => livewire('admin.forms.form-builder', values.map((v, i) => `
        <input type="text" wire:model="field.options_json.${i}.value" value="${v}">
    `).join(''));

    it('drops orphan indices instead of merging them forever', () => {
        const three = mount(rows(['a', 'b', 'c']));
        captureNow(three);
        expect(Object.keys(readEntry(SCOPE, PATH).fields)).toHaveLength(3);

        // Admin deletes a row; Livewire reindexes to 0..1 and re-renders.
        const two = mount(rows(['a', 'c']));
        captureNow(two);

        const keys = Object.keys(readEntry(SCOPE, PATH).fields);
        expect(keys).toHaveLength(2);
        expect(keys.some((k) => k.endsWith('.2.value'))).toBe(false);
    });

    it('a post-deletion draft is still restorable (was permanently stuck)', () => {
        const three = mount(rows(['a', 'b', 'c']));
        captureNow(three);
        const two = mount(rows(['a', 'c']));
        captureNow(two);

        const fresh = mount(rows(['', '']));
        const plan = planRestore(fresh, readEntry(SCOPE, PATH).fields);

        expect(plan.rowMismatch).toBe(0);
        expect(plan.count).toBe(2);
        restoreFields(fresh, readEntry(SCOPE, PATH).fields);
        expect(fresh.querySelectorAll('input')[1].value).toBe('c');
    });

    it('still preserves an indexed group that is NOT currently rendered', () => {
        const withRepeater = mount(rows(['a', 'b']));
        captureNow(withRepeater);

        // Modal closed: the repeater is gone from the DOM entirely.
        const withoutRepeater = mount(livewire('admin.forms.form-builder',
            '<input type="text" wire:model="meta.title_en" value="Survey">'));
        captureNow(withoutRepeater);

        const keys = Object.keys(readEntry(SCOPE, PATH).fields);
        expect(keys.filter((k) => k.includes('options_json'))).toHaveLength(2);
    });
});

// ---------------------------------------------------------------------------

describe('equal index sets are not proof of row identity', () => {
    const rows = (values) => livewire('admin.forms.form-builder', values.map((v, i) => `
        <input type="text" wire:model="field.options_json.${i}.value" value="${v}">
    `).join(''));

    it('refuses to refill a repeater that still has content on screen', () => {
        // Draft [A,B,C]. Admin deletes B and adds a blank row: the DOM is back to
        // indices {0,1,2}, so set-equality alone would write B into row 1.
        const drafted = mount(rows(['A', 'B', 'C']));
        const fields = captureNow(drafted);

        const shifted = mount(rows(['A', 'C', '']));
        const plan = planRestore(shifted, fields);

        expect(plan.count).toBe(0);
        expect(plan.rowMismatch).toBeGreaterThan(0);

        restoreFields(shifted, fields);
        const values = [...shifted.querySelectorAll('input')].map((el) => el.value);
        expect(values).toEqual(['A', 'C', '']);
    });

    it('still restores when the whole repeater is blank', () => {
        const drafted = mount(rows(['A', 'B', 'C']));
        const fields = captureNow(drafted);

        const blank = mount(rows(['', '', '']));
        expect(planRestore(blank, fields).count).toBe(3);
        restoreFields(blank, fields);
        expect([...blank.querySelectorAll('input')].map((el) => el.value)).toEqual(['A', 'B', 'C']);
    });

    it('isEmptyValue treats blanks, false and [] as empty but keeps 0 and false-y strings', () => {
        expect(isEmptyValue('')).toBe(true);
        expect(isEmptyValue('   ')).toBe(true);
        expect(isEmptyValue(null)).toBe(true);
        expect(isEmptyValue(false)).toBe(true);
        expect(isEmptyValue([])).toBe(true);
        expect(isEmptyValue('0')).toBe(false);
        expect(isEmptyValue(true)).toBe(false);
        expect(isEmptyValue(['a'])).toBe(false);
    });
});

// ---------------------------------------------------------------------------

describe('component identity edge cases', () => {
    it('falls back to document order when wire:snapshot is absent or malformed', () => {
        document.body.innerHTML = `<main data-autosave-root data-autosave-scope="${SCOPE}">
            <div wire:id="a"><input type="text" wire:model="x" value="1"></div>
            <div wire:id="b" wire:snapshot="{not json"><input type="text" wire:model="x" value="2"></div>
        </main>`;
        const root = document.querySelector('[data-autosave-root]');
        const [first, second] = root.querySelectorAll('input');

        expect(componentScopeFor(first)).toBe('c0');
        expect(componentScopeFor(second)).toBe('c1');
        // Distinct namespaces, so the two `x` bindings never collide.
        expect(Object.keys(collectFields(root))).toHaveLength(2);
    });

    it('disambiguates two instances of the SAME component by ordinal', () => {
        const root = mount(
            livewire('admin.shared.thing', '<input type="text" wire:model="v" value="one">', 'lw-1')
            + livewire('admin.shared.thing', '<input type="text" wire:model="v" value="two">', 'lw-2')
        );
        const [a, b] = root.querySelectorAll('input');

        expect(componentScopeFor(a)).toBe('admin.shared.thing#0');
        expect(componentScopeFor(b)).toBe('admin.shared.thing#1');

        const fields = collectFields(root);
        expect(Object.keys(fields)).toHaveLength(2);
        expect(fields['admin.shared.thing#1|scalar:v'].value).toBe('two');
    });
});

// ---------------------------------------------------------------------------

describe('a failed save says so instead of looking like "not saved yet"', () => {
    /**
     * Mount a page on which the admin HAS work at risk.
     *
     * The notice is gated on that, so every test here has to establish it —
     * which is also the only state the notice is meant for.
     */
    function mountWithDraft(markup = '<input type="text" wire:model="a" value="A">') {
        const root = mount(livewire('x', markup));
        captureNow(root);
        return root;
    }

    // The hook is request-global, so it also sees wire:poll traffic. Warning
    // someone who has typed nothing is the wolf-cry the module's own docblock
    // warns against — eight views poll, one of them layout-wide at 300s.
    it('stays SILENT when a background poll fails on an untouched page', () => {
        const root = mount(livewire('x', '<input type="text" wire:model="a" value="">'));

        expect(handleSaveFailure(500)).toBeNull();
        expect(root.querySelector('[data-autosave-error]')).toBeNull();
    });

    // Checking after capturing would manufacture the draft whose existence is
    // then reported — self-fulfilling, and it litters storage on a page the
    // admin never touched.
    it('creates no draft entry for a page the admin never typed on', () => {
        mount(livewire('x', '<input type="text" wire:model="a" value="server value">'));

        handleSaveFailure(419);

        expect(readEntry(SCOPE, locationKey())).toBeNull();
        expect(localStorage.length).toBe(0);
    });

    it('names an expired session (419) — a known bug class in this app', () => {
        const root = mountWithDraft();
        const notice = handleSaveFailure(419);

        expect(notice).not.toBeNull();
        expect(notice.getAttribute('data-autosave-error-status')).toBe('419');
        expect(notice.querySelector('[data-autosave-error-message]').textContent)
            .toBe(DEFAULT_I18N.sessionExpired);
        expect(root.querySelector('[data-autosave-error]')).not.toBeNull();
    });

    it('distinguishes unreachable server from a server-side error', () => {
        mountWithDraft();
        expect(handleSaveFailure(503).querySelector('[data-autosave-error-message]').textContent)
            .toBe(DEFAULT_I18N.offline);

        mountWithDraft();
        expect(handleSaveFailure(500).querySelector('[data-autosave-error-message]').textContent)
            .toBe('Your changes could NOT be saved (error 500). Nothing was saved.');

        // The commit hook forwards no payload at all (livewire.esm.js:7954), so
        // an undefined status must still produce a sensible message.
        mountWithDraft();
        expect(handleSaveFailure(undefined).querySelector('[data-autosave-error-message]').textContent)
            .toBe(DEFAULT_I18N.offline);
    });

    // The capture timer is module-global and 400ms long, so the keystroke that
    // triggered the save can still be pending when the 419 lands.
    it('flushes the pending capture so the in-flight edit is not lost', () => {
        const root = mount(livewire('x', '<input type="text" wire:model="a" value="">'));
        const input = root.querySelector('input');
        init();

        input.value = 'typed but not yet debounced';
        input.dispatchEvent(new Event('input', { bubbles: true }));
        expect(readEntry(SCOPE, locationKey())).toBeNull();

        handleSaveFailure(419);

        expect(readEntry(SCOPE, locationKey()).fields['x|scalar:a'].value)
            .toBe('typed but not yet debounced');
    });

    it('promises a recoverable draft only because one already existed', () => {
        mountWithDraft();
        expect(handleSaveFailure(419).querySelector('[data-autosave-error-draft-note]').textContent)
            .toBe(DEFAULT_I18N.draftKept);

        // A list page holds nothing capturable, so there is nothing at risk and
        // therefore nothing to say.
        localStorage.clear();
        mount(livewire('admin.forms.forms-table',
            '<input type="search" wire:model.live="search" value="x">'));
        expect(handleSaveFailure(419)).toBeNull();
    });

    it('never stacks duplicate notices, and Dismiss removes it', () => {
        const root = mountWithDraft();
        handleSaveFailure(419);
        handleSaveFailure(500);

        expect(root.querySelectorAll('[data-autosave-error]')).toHaveLength(1);
        expect(root.querySelector('[data-autosave-error]')
            .getAttribute('data-autosave-error-status')).toBe('500');

        root.querySelector('[data-autosave-error-dismiss]').click();
        expect(root.querySelector('[data-autosave-error]')).toBeNull();
    });

    it('uses tenant-admin design tokens (sharp, no dark:, no raw hex)', () => {
        mountWithDraft();
        const html = handleSaveFailure(419).outerHTML;

        expect(html).toContain('border-l-status-danger');
        expect(html).toContain('bg-surface-alt');
        expect(html).not.toMatch(/dark:/);
        expect(html).not.toMatch(/rounded/);
        expect(html).not.toMatch(/#[0-9a-fA-F]{6}/);
    });

    it('retires the notice once a commit succeeds again', () => {
        const root = mountWithDraft();
        handleSaveFailure(419);
        expect(root.querySelector('[data-autosave-error]')).not.toBeNull();

        clearSaveError();
        expect(root.querySelector('[data-autosave-error]')).toBeNull();
    });

    // The module hardcodes no user-facing English: every string arrives as a
    // data-autosave-i18n-* attribute from layouts/dashboard.blade.php. These are
    // the REAL strings from lang/ne/js.php, so this pins the exact attribute
    // names the layout emits — rename one on either side and this fails.
    // (The PHP counterpart, AutosaveTranslationWiringTest, guards the other two
    // legs: en/ne key parity and the layout actually emitting each attribute.)
    it('renders the admin\'s own language, not the English fallback', () => {
        const ne = {
            saveFailed: 'तपाईंका परिवर्तनहरू सुरक्षित हुन सकेनन् (त्रुटि :status)। सर्भरमा केही पनि पठाइएन।',
            sessionExpired: 'तपाईंको सत्र समाप्त भएकाले परिवर्तनहरू सुरक्षित भएनन्। अर्को ट्याबमा पुनः लग इन गरेर मात्र सुरक्षित गर्नुहोस्।',
            offline: 'सर्भरसम्म पुग्न सकिएन, त्यसैले परिवर्तनहरू सुरक्षित भएनन्। आफ्नो जडान जाँच गरी पुन: प्रयास गर्नुहोस्।',
            draftKept: 'तपाईंले टाइप गर्नुभएको सामग्री यही ब्राउजरमा सुरक्षित छ — पृष्ठ पुनः लोड गर्नुभयो भने पुनःस्थापना गर्ने विकल्प देखिनेछ।',
            dismiss: 'बन्द गर्नुहोस्',
        };
        document.body.innerHTML = `<main data-autosave-root data-autosave-scope="${SCOPE}"
            data-autosave-i18n-save-failed="${ne.saveFailed}"
            data-autosave-i18n-session-expired="${ne.sessionExpired}"
            data-autosave-i18n-offline="${ne.offline}"
            data-autosave-i18n-draft-kept="${ne.draftKept}"
            data-autosave-i18n-dismiss="${ne.dismiss}">
            <div wire:id="lw-x"><input type="text" wire:model="a" value="A"></div>
        </main>`;
        const root = document.querySelector('[data-autosave-root]');
        captureNow(root);

        const expired = handleSaveFailure(419);
        expect(expired.querySelector('[data-autosave-error-message]').textContent)
            .toBe(ne.sessionExpired);
        expect(expired.querySelector('[data-autosave-error-draft-note]').textContent)
            .toBe(ne.draftKept);
        expect(expired.querySelector('[data-autosave-error-dismiss]').textContent)
            .toBe(ne.dismiss);

        // :status is substituted in JS, so the placeholder must survive
        // translation and be filled with the real code.
        clearSaveError(root);
        const failed = handleSaveFailure(500);
        expect(failed.querySelector('[data-autosave-error-message]').textContent)
            .toBe(ne.saveFailed.replace(':status', '500'));
        expect(failed.querySelector('[data-autosave-error-message]').textContent)
            .not.toContain(':status');

        clearSaveError(root);
        expect(handleSaveFailure(503).querySelector('[data-autosave-error-message]').textContent)
            .toBe(ne.offline);
    });

    // Livewire's own page-expiry handling and failure modal must keep working:
    // we report, we do not suppress.
    it('hooks `request` (the only fail carrying a status) and never preventDefaults', () => {
        const root = mountWithDraft();
        const hooks = {};
        const preventDefault = vi.fn();
        window.Livewire = { hook: (name, cb) => { hooks[name] = cb; } };

        registerLivewireFailureHook();
        expect(typeof hooks.request).toBe('function');

        let failCb = null;
        hooks.request({ fail: (cb) => { failCb = cb; } });
        failCb({ status: 419, content: '<html>expired</html>', preventDefault });

        expect(root.querySelector('[data-autosave-error]')).not.toBeNull();
        expect(preventDefault).not.toHaveBeenCalled();
        delete window.Livewire;
    });
});

// ---------------------------------------------------------------------------

describe('a non-redirecting commit leaves the draft completely alone', () => {
    /**
     * Regression guard for a v3 prune that was reverted.
     *
     * The commit hook's succeed callback fires for EVERY non-redirecting commit
     * on the page, including background ones from unrelated components:
     * dashboard.blade.php:296 puts <livewire:admin.sms-status-indicator> on every
     * admin page with wire:init="loadStatus" + wire:poll.300s="refreshStatus",
     * both NAMED methods, so both carry commit.calls. Anything that mutates
     * storage from here runs on page load and then on a 300s timer everywhere —
     * every 2s on the id-card generator.
     *
     * `$refresh` is the control: Livewire commits it as `$commit` with NO calls,
     * which is why a calls-based gate cannot tell background traffic apart.
     */
    function fireCommit(hooks, { calls, redirect }) {
        const succeeds = [];
        hooks.commit({
            commit: { calls },
            succeed: (cb) => succeeds.push(cb),
        });
        succeeds.forEach((cb) => cb({
            snapshot: JSON.stringify({ memo: { errors: {} } }),
            effects: redirect ? { redirect: '/admin/notes' } : {},
        }));
    }

    function withLivewire(fn) {
        const hooks = {};
        const previous = window.Livewire;
        window.Livewire = { hook: (name, cb) => { hooks[name] = cb; } };
        try { return fn(hooks); } finally { window.Livewire = previous; }
    }

    it('survives the layout-wide poll that ticks on every admin page', () => {
        const root = mount(livewire('admin.notes.note-page',
            '<input type="text" wire:model="editingTitle" value="Groceries">'));
        captureNow(root);
        const before = JSON.stringify(readEntry(SCOPE, locationKey()).fields);

        withLivewire((hooks) => {
            registerLivewireHook(root);
            // The sms-status-indicator's wire:poll.300s="refreshStatus".
            fireCommit(hooks, { calls: [{ method: 'refreshStatus' }], redirect: false });
            // An inline sub-action that succeeds in place (bug B4's shape).
            fireCommit(hooks, { calls: [{ method: 'saveItem' }], redirect: false });
            // Merely opening a row for editing.
            fireCommit(hooks, { calls: [{ method: 'edit', params: [5] }], redirect: false });
        });

        const after = readEntry(SCOPE, locationKey());
        expect(after).not.toBeNull();
        expect(JSON.stringify(after.fields)).toBe(before);
        expect(sessionStorage.getItem(PENDING_CLEAR_KEY)).toBeNull();
    });

    it('still marks the draft for clearing when the commit REDIRECTS', () => {
        const root = mount(livewire('admin.notes.note-page',
            '<input type="text" wire:model="editingTitle" value="Groceries">'));
        captureNow(root);

        withLivewire((hooks) => {
            registerLivewireHook(root);
            fireCommit(hooks, { calls: [{ method: 'save' }], redirect: true });
        });

        expect(sessionStorage.getItem(PENDING_CLEAR_KEY)).not.toBeNull();
        consumePendingClear();
        expect(readEntry(SCOPE, locationKey())).toBeNull();
    });
});

// ---------------------------------------------------------------------------

describe('TTL and GC sweep', () => {
    it('treats an entry older than the TTL as absent and deletes it', () => {
        localStorage.setItem(storageKey(SCOPE, PATH), JSON.stringify({
            savedAt: Date.now() - MAX_AGE_MS - 1000,
            scope: SCOPE,
            fields: { 'x|scalar:a': { kind: 'scalar', value: 'old' } },
        }));

        expect(readEntry(SCOPE, PATH)).toBeNull();
        expect(localStorage.getItem(storageKey(SCOPE, PATH))).toBeNull();
    });

    it('sweeps expired, unparseable and legacy entries but keeps mine', () => {
        const fresh = { savedAt: Date.now(), scope: SCOPE, fields: { a: 1 } };
        localStorage.setItem(storageKey(SCOPE, '/admin/forms/1/edit'), JSON.stringify(fresh));
        localStorage.setItem(storageKey(SCOPE, '/admin/news/2/edit'), JSON.stringify({ ...fresh, savedAt: Date.now() - MAX_AGE_MS - 1 }));
        localStorage.setItem(storageKey(SCOPE, '/admin/broken'), 'not json');
        localStorage.setItem('fewaoms:autosave:v1:/admin/legacy', JSON.stringify(fresh));
        localStorage.setItem('unrelated:key', 'keep me');

        expect(gcSweep(SCOPE)).toBe(3);
        expect(localStorage.getItem(storageKey(SCOPE, '/admin/forms/1/edit'))).not.toBeNull();
        expect(localStorage.getItem('unrelated:key')).toBe('keep me');
    });

    // Regression (review finding 4): gcSweep used to delete every foreign-scope
    // entry on EVERY page load. AdminNavBuilder derives $isAdmin from the ROUTE,
    // and this layout also serves the member portal, so one admin opening /you in
    // a second tab could silently destroy their own half-finished admin draft.
    it('NEVER deletes another identity\'s draft on a routine sweep', () => {
        const other = { savedAt: Date.now(), scope: 't7:u12', fields: { a: 1 } };
        localStorage.setItem(storageKey('t7:u12', '/you'), JSON.stringify(other));
        localStorage.setItem(storageKey(SCOPE, '/admin/forms/1/edit'), JSON.stringify({ savedAt: Date.now(), scope: SCOPE, fields: { b: 2 } }));

        expect(gcSweep(SCOPE)).toBe(0);
        expect(localStorage.getItem(storageKey('t7:u12', '/you'))).not.toBeNull();
        // …and it is still never OFFERED to the wrong identity.
        expect(readEntry(SCOPE, '/you')).toBeNull();
    });

    it('evicts foreign scopes ONLY via the quota-reclaim path', () => {
        localStorage.setItem(storageKey('t7:u12', '/you'), JSON.stringify({ savedAt: Date.now(), scope: 't7:u12', fields: {} }));
        localStorage.setItem(storageKey(SCOPE, '/mine'), JSON.stringify({ savedAt: Date.now(), scope: SCOPE, fields: {} }));

        expect(evictOtherScopes(SCOPE)).toBe(1);
        expect(localStorage.getItem(storageKey('t7:u12', '/you'))).toBeNull();
        expect(localStorage.getItem(storageKey(SCOPE, '/mine'))).not.toBeNull();
    });

    it('submitting the logout form drops this identity\'s drafts', () => {
        // The logout <form> lives in the layout header, OUTSIDE the autosave root,
        // so this also pins that the listener is bound on `document`.
        document.body.innerHTML = `
            <form data-autosave-logout action="/admin/logout" method="POST"></form>
            <main data-autosave-root data-autosave-scope="${SCOPE}">
                <input type="text" wire:model="a" value="A">
            </main>`;
        delete document.__fewaAutosaveLogoutBound;
        init();

        captureNow(document.querySelector('[data-autosave-root]'));
        expect(readEntry(SCOPE, PATH)).not.toBeNull();

        document.querySelector('[data-autosave-logout]')
            .dispatchEvent(new Event('submit', { bubbles: true, cancelable: true }));

        expect(readEntry(SCOPE, PATH)).toBeNull();
    });

    it('clearScope removes only that identity on logout', () => {
        localStorage.setItem(storageKey(SCOPE, '/a'), JSON.stringify({ savedAt: Date.now(), scope: SCOPE, fields: {} }));
        localStorage.setItem(storageKey(SCOPE, '/b'), JSON.stringify({ savedAt: Date.now(), scope: SCOPE, fields: {} }));
        localStorage.setItem(storageKey('t7:a99', '/a'), JSON.stringify({ savedAt: Date.now(), scope: 't7:a99', fields: {} }));

        expect(clearScope(SCOPE)).toBe(2);
        expect(localStorage.getItem(storageKey('t7:a99', '/a'))).not.toBeNull();
    });
});
