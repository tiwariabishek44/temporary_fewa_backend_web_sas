{{--
    Composite day/month/year date widget — AD (Gregorian) and/or BS (Bikram Sambat).

    Props
    -----
    $name      string   HTML name prefix (e.g. "answers[dob]").
                        Produces $name[calendar], $name[date], $name[bs][y/m/d].
                        Unused in Livewire mode (wireModel takes over).
    $allowed   array    e.g. ['ad'], ['bs'], ['ad','bs'] — from CalendarSystem::normalize().
    $default   string   Tenant default calendar: 'ad'|'bs'. Used to pick the initial
                        active calendar when both are allowed and no pre-filled value exists.
    $mode      string   'toggle' (default) | 'side_by_side' — how to render both calendars.
    $value     ?string  Pre-filled AD date as 'YYYY-MM-DD' (null = empty).
    $valueBs   ?array   Pre-filled BS date as ['y'=>int,'m'=>int,'d'=>int] (null = empty).
    $locale    string   'en'|'ne' — for BS month names. Defaults to app()->getLocale().
    $required  bool     Whether to mark fields required.
    $wireModel ?string  When set, renders in Livewire/Alpine mode: Alpine x-data two-way-binds
                        to the Livewire property via @entangle($wireModel). The bound value
                        is a structured object: {calendar:'ad'|'bs', date:'YYYY-MM-DD'|'',
                        bs:{y:int|'',m:int|'',d:int|''}}. When null (default), plain-POST
                        mode is used — no change to existing behaviour.

    Input-name contract (load-bearing — Plans 2 & 3 assert these exact names)
    --------------------------------------------------------------------------
    PLAIN-POST MODE (wireModel === null):
    Hidden  name="$name[calendar]"            data-cd-calendar   = 'ad'|'bs'
    AD selects (NO name — do not submit)       data-cd-ad-y / -ad-m / -ad-d
    AD hidden  name="$name[date]"             data-cd-ad-canonical  = 'YYYY-MM-DD'
    BS selects (submit)  name="$name[bs][y]"  data-cd-bs-y
                         name="$name[bs][m]"  data-cd-bs-m
                         name="$name[bs][d]"  data-cd-bs-d

    LIVEWIRE MODE (wireModel set):
    All state lives in Alpine / Livewire. No name attributes emitted.
--}}
@php
    use App\Support\Forms\CalendarSystem;
    use App\Support\Calendar\NepaliCalendar;

    $name      ??= '';   // unused in Livewire mode; required for plain-POST mode
    $locale    ??= app()->getLocale();
    $allowed   ??= [CalendarSystem::AD];
    $default   ??= CalendarSystem::AD;
    $mode      ??= 'toggle';
    $value     ??= null;
    $valueBs   ??= null;
    $required  ??= false;
    $wireModel ??= null;

    // Defensive coercion (load-bearing — this component has multiple callers).
    // A date registration field's stored value is STRUCTURED, e.g.
    //   ['calendar'=>'ad','date'=>'1990-01-01','bs'=>['y'=>..,'m'=>..,'d'=>..]]
    // or a bare ['date'=>'1990-01-01']. When such an array reaches $value the
    // preg_match() below threw "Argument #2 must be of type string, array given"
    // (the prod 500 on the registration date step). Coerce $value to ?string
    // here — pulling the inner AD 'date' out of the array — BEFORE any preg_match.
    // If the array carries a BS triplet under 'bs' and no $valueBs was passed
    // explicitly, adopt it so BS pre-fill still works.
    if (is_array($value)) {
        $valueBs ??= (isset($value['bs']) && is_array($value['bs'])) ? $value['bs'] : null;
        $value = (isset($value['date']) && is_string($value['date']) && $value['date'] !== '')
            ? $value['date']
            : null;
    } elseif ($value !== null && ! is_string($value)) {
        // Any other non-string scalar (int/bool/etc.) — never feed it to preg_match.
        $value = (string) $value;
    }

    // $valueBs must stay an array|null for the BS parse below; a stray non-array
    // (e.g. a string slipped through) is treated as "no BS pre-fill".
    if ($valueBs !== null && ! is_array($valueBs)) {
        $valueBs = null;
    }

    // Both AD years (gregorian) for the AD year select
    $adMinYear = 1900;
    $adMaxYear = (int) date('Y') + 10;

    // BS ranges
    $cal      = app(NepaliCalendar::class);
    [$bsMin, $bsMax] = $cal->yearRange(); // 1970..2099

    // AD months (1-12)
    $adMonths = [];
    for ($m = 1; $m <= 12; $m++) {
        $adMonths[] = [
            'value' => $m,
            'label' => date('F', mktime(0, 0, 0, $m, 1)),
        ];
    }

    // BS months from NepaliCalendar
    $bsMonths = $cal->months($locale);

    // Parse pre-filled AD value
    $adYear  = null;
    $adMonth = null;
    $adDay   = null;
    if ($value && preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $value, $adParts)) {
        $adYear  = (int) $adParts[1];
        $adMonth = (int) $adParts[2];
        $adDay   = (int) $adParts[3];
    }

    // Parse pre-filled BS value
    $bsYear  = isset($valueBs['y']) ? (int) $valueBs['y'] : null;
    $bsMonth = isset($valueBs['m']) ? (int) $valueBs['m'] : null;
    $bsDay   = isset($valueBs['d']) ? (int) $valueBs['d'] : null;

    // Determine initial active calendar
    $both = count($allowed) > 1;
    if ($both) {
        if ($valueBs !== null) {
            $initialCalendar = CalendarSystem::BS;
        } elseif ($value !== null) {
            $initialCalendar = CalendarSystem::AD;
        } else {
            $initialCalendar = $default;
        }
    } else {
        $initialCalendar = $allowed[0];
    }

    // AD: how many days in the pre-filled month?
    $adDaysInMonth = ($adYear && $adMonth)
        ? (int) date('t', mktime(0, 0, 0, $adMonth, 1, $adYear))
        : 31;

    // BS: how many days in the pre-filled BS month?
    $bsDaysInMonth = ($bsYear && $bsMonth)
        ? $cal->daysInMonth($bsYear, $bsMonth)
        : 32; // max possible; JS will prune on load

    // Whether the BS calendar JSON data partial should be emitted.
    // The partial is included below only when a BS group is rendered.
    $hasBs = in_array(CalendarSystem::BS, $allowed, true);
    $hasAd = in_array(CalendarSystem::AD, $allowed, true);
@endphp

@if ($wireModel !== null)
{{-- ══════════════════════════════════════════════════════════════════════════
     LIVEWIRE / ALPINE MODE
     @entangle two-way-binds the Livewire property to an Alpine x-data object:
       { calendar: 'ad'|'bs', date: 'YYYY-MM-DD'|'', bs: { y: int|'', m: int|'', d: int|'' } }
     No name= attributes are emitted; Livewire reads the property directly.
══════════════════════════════════════════════════════════════════════════ --}}

{{-- BS calendar data injection (once per page; the partial guards against duplicates) --}}
@if ($hasBs)
    @include('components.forms._bs-calendar-data', ['locale' => $locale])
@endif

@php
    // Encode static data for Alpine init
    $adMonthsJson  = json_encode(array_map(fn($m) => ['value' => $m['value'], 'label' => $m['label']], $adMonths), JSON_THROW_ON_ERROR);
    $bsMonthsJson  = json_encode(array_map(fn($m) => ['value' => $m['value'], 'label' => $m['label']], $bsMonths), JSON_THROW_ON_ERROR);
    $allowedJson   = json_encode($allowed, JSON_THROW_ON_ERROR);

    // Initial state for the entangled object (server-side pre-fill)
    $initCalendar  = $initialCalendar;
    $initDate      = $value ?? '';
    $initBsY       = $bsYear ?? '';
    $initBsM       = $bsMonth ?? '';
    $initBsD       = $bsDay ?? '';

    $initStateJson = json_encode([
        'calendar' => $initCalendar,
        'date'     => $initDate,
        'bs'       => ['y' => $initBsY, 'm' => $initBsM, 'd' => $initBsD],
    ], JSON_THROW_ON_ERROR);
@endphp

{{--
    RACE FIX (do NOT "simplify" away) — synchronous push to the Livewire property.

    `field: $wire.entangle(...)` propagates an Alpine mutation to the Livewire
    component property ASYNCHRONOUSLY (on Alpine's next reactive tick) in
    Livewire 3.8. Reproduced live on prod: after picking a BS date,
    `Alpine.$data(el).field` already held the value while `$wire.get(path)` in the
    SAME tick still returned the STALE seed; it only caught up a tick later. The
    admin member-create form co-locates an `applicant_photo` file input
    (`wire:model="fieldFiles.applicant_photo"`) whose upload fires a Livewire
    commit; if that commit (or a fast Save) races ahead of the entangle flush, the
    component ships the EMPTY seed for the date field and server-side validation
    fires "The <label> field is required" for a date the user visibly picked.
    (The public wizard never co-locates a file upload on the same round-trip, so
    it never raced — which is why public applications saved DOB fine.)

    Fix: after every USER-driven mutation, call `$wire.set(path, field, false)` —
    it updates the Livewire property SYNCHRONOUSLY (immediate `$wire.get` reflects
    it) and network-DEFERRED (`false` = no round-trip; the value rides the next
    real commit). Idempotent (same value), so it can't loop with the entangle,
    which is kept for reads/pre-fill. See _syncField() below. NOT applied in
    init() — pre-fill must not push a seed back to the server.
--}}
<div
    data-composite-date-lw="{{ $name }}"
    x-data="{
        field: $wire.entangle(@js($wireModel)),
        wireModelPath: @js($wireModel),
        adMonths: {{ $adMonthsJson }},
        bsMonths: {{ $bsMonthsJson }},
        allowed: {{ $allowedJson }},
        adMinYear: {{ $adMinYear }},
        adMaxYear: {{ $adMaxYear }},
        get hasBs() { return this.allowed.includes('bs'); },
        get hasAd() { return this.allowed.includes('ad'); },
        get both() { return this.allowed.length > 1; },
        get mode() { return '{{ $mode }}'; },
        get active() { return this.field ? this.field.calendar : '{{ $initCalendar }}'; },
        get adY() { return this.field ? (this.field.date ? parseInt(this.field.date.split('-')[0]) || '' : '') : ''; },
        get adM() { return this.field ? (this.field.date ? parseInt(this.field.date.split('-')[1]) || '' : '') : ''; },
        get adD() { return this.field ? (this.field.date ? parseInt(this.field.date.split('-')[2]) || '' : '') : ''; },
        get bsY() { return this.field && this.field.bs ? (this.field.bs.y || '') : ''; },
        get bsM() { return this.field && this.field.bs ? (this.field.bs.m || '') : ''; },
        get bsD() { return this.field && this.field.bs ? (this.field.bs.d || '') : ''; },
        adYearOptions() {
            const opts = [];
            for (let y = this.adMaxYear; y >= this.adMinYear; y--) opts.push(y);
            return opts;
        },
        adDayCount() {
            const y = this.adY; const m = this.adM;
            if (!y || !m) return 31;
            return new Date(y, m, 0).getDate();
        },
        adDayOptions() {
            const n = this.adDayCount(); const o = [];
            for (let d = 1; d <= n; d++) o.push(d);
            return o;
        },
        bsDayCount() {
            const y = this.bsY; const m = this.bsM;
            if (!y || !m) return 32;
            const cal = window.__bsCalendar;
            if (!cal || !cal.monthDays) return 32;
            const yd = cal.monthDays[y];
            if (!yd) return 32;
            return yd[m] || 32;
        },
        bsDayOptions() {
            const n = this.bsDayCount(); const o = [];
            for (let d = 1; d <= n; d++) o.push(d);
            return o;
        },
        bsYearOptions() {
            const cal = window.__bsCalendar;
            const minY = cal ? cal.minYear : {{ $bsMin }};
            const maxY = cal ? cal.maxYear : {{ $bsMax }};
            const opts = [];
            for (let y = maxY; y >= minY; y--) opts.push(y);
            return opts;
        },
        _syncField() {
            // Push the current value straight to the Livewire property:
            // synchronous (immediate $wire.get reflects it) + network-deferred
            // (`false`) so a racing commit / fast Save can never ship the stale
            // entangle seed. See the RACE FIX comment above the x-data.
            this.$wire.set(this.wireModelPath, this.field, false);
        },
        switchCalendar(cal) {
            if (!this.field) return;
            if (cal === 'ad') {
                this.field = { ...this.field, calendar: 'ad', bs: { y: '', m: '', d: '' } };
            } else {
                this.field = { ...this.field, calendar: 'bs', date: '' };
            }
            this._syncField();
        },
        setAdY(y) {
            if (!this.field) return;
            const yInt = parseInt(y) || '';
            const m = this.adM; const d = this.adD;
            let newD = d;
            if (yInt && m) {
                const max = new Date(yInt, m, 0).getDate();
                if (d > max) newD = max;
            }
            // Editing an AD sub-field makes AD the active calendar, so the value's
            // 'calendar' flag always matches the group the user actually filled —
            // even in side_by_side mode where no toggle/switchCalendar ever runs.
            this.field = { ...this.field, calendar: 'ad', date: this._buildAdDate(yInt, m, newD) };
            this._syncField();
        },
        setAdM(m) {
            if (!this.field) return;
            const mInt = parseInt(m) || '';
            const y = this.adY; const d = this.adD;
            let newD = d;
            if (y && mInt) {
                const max = new Date(y, mInt, 0).getDate();
                if (d > max) newD = max;
            }
            this.field = { ...this.field, calendar: 'ad', date: this._buildAdDate(y, mInt, newD) };
            this._syncField();
        },
        setAdD(d) {
            if (!this.field) return;
            const dInt = parseInt(d) || '';
            this.field = { ...this.field, calendar: 'ad', date: this._buildAdDate(this.adY, this.adM, dInt) };
            this._syncField();
        },
        _buildAdDate(y, m, d) {
            if (!y || !m || !d) return '';
            return String(y).padStart(4,'0') + '-' + String(m).padStart(2,'0') + '-' + String(d).padStart(2,'0');
        },
        setBsY(y) {
            if (!this.field) return;
            const yInt = parseInt(y) || '';
            const m = this.bsM; let d = this.bsD;
            if (yInt && m) {
                const cal = window.__bsCalendar;
                if (cal && cal.monthDays && cal.monthDays[yInt] && cal.monthDays[yInt][m]) {
                    const max = cal.monthDays[yInt][m];
                    if (d > max) d = max;
                }
            }
            // Editing a BS sub-field makes BS the active calendar (see setAdY).
            this.field = { ...this.field, calendar: 'bs', bs: { y: yInt, m, d } };
            this._syncField();
        },
        setBsM(m) {
            if (!this.field) return;
            const mInt = parseInt(m) || '';
            const y = this.bsY; let d = this.bsD;
            if (y && mInt) {
                const cal = window.__bsCalendar;
                if (cal && cal.monthDays && cal.monthDays[y] && cal.monthDays[y][mInt]) {
                    const max = cal.monthDays[y][mInt];
                    if (d > max) d = max;
                }
            }
            this.field = { ...this.field, calendar: 'bs', bs: { y, m: mInt, d } };
            this._syncField();
        },
        setBsD(d) {
            if (!this.field) return;
            const dInt = parseInt(d) || '';
            this.field = { ...this.field, calendar: 'bs', bs: { y: this.bsY, m: this.bsM, d: dInt } };
            this._syncField();
        },
        init() {
            if (!this.field || Array.isArray(this.field)) {
                this.field = {{ $initStateJson }};
            }
        },
    }"
    class="space-y-2"
>
    {{-- Toggle switch (shown only when both calendars are allowed and mode=toggle) --}}
    @if ($both && $mode === 'toggle')
        <div class="flex gap-1">
            <button type="button"
                    @click="switchCalendar('ad')"
                    :class="active === 'ad'
                        ? 'border-brand-primary bg-brand-primary text-white'
                        : 'border-border bg-surface text-text hover:border-brand-primary hover:text-brand-primary'"
                    class="px-3 py-1 text-xs font-semibold border transition-colors">
                AD
            </button>
            <button type="button"
                    @click="switchCalendar('bs')"
                    :class="active === 'bs'
                        ? 'border-brand-primary bg-brand-primary text-white'
                        : 'border-border bg-surface text-text hover:border-brand-primary hover:text-brand-primary'"
                    class="px-3 py-1 text-xs font-semibold border transition-colors">
                BS
            </button>
        </div>
    @endif

    {{-- ════ AD GROUP (Livewire mode) ════ --}}
    @if ($hasAd)
        <div class="flex gap-2"
             @if ($both && $mode === 'toggle') x-show="active === 'ad'" @endif>

            {{-- AD Year --}}
            <select aria-label="Year (AD)"
                    @if ($required && ! $both) required @endif
                    :value="adY"
                    @change="setAdY($event.target.value)"
                    class="block w-28 rounded border border-border bg-surface px-2 py-2 text-sm text-text focus:border-brand-primary focus:outline-none focus:ring-1 focus:ring-brand-primary">
                <option value="">YY</option>
                <template x-for="y in adYearOptions()" :key="y">
                    <option :value="y" :selected="adY === y" x-text="y"></option>
                </template>
            </select>

            {{-- AD Month --}}
            <select aria-label="Month (AD)"
                    @if ($required && ! $both) required @endif
                    :value="adM"
                    @change="setAdM($event.target.value)"
                    class="block flex-1 rounded border border-border bg-surface px-2 py-2 text-sm text-text focus:border-brand-primary focus:outline-none focus:ring-1 focus:ring-brand-primary">
                <option value="">MM</option>
                <template x-for="mo in adMonths" :key="mo.value">
                    <option :value="mo.value" :selected="adM === mo.value" x-text="mo.label"></option>
                </template>
            </select>

            {{-- AD Day --}}
            <select aria-label="Day (AD)"
                    @if ($required && ! $both) required @endif
                    :value="adD"
                    @change="setAdD($event.target.value)"
                    class="block w-20 rounded border border-border bg-surface px-2 py-2 text-sm text-text focus:border-brand-primary focus:outline-none focus:ring-1 focus:ring-brand-primary">
                <option value="">DD</option>
                <template x-for="d in adDayOptions()" :key="d">
                    <option :value="d" :selected="adD === d" x-text="d"></option>
                </template>
            </select>
        </div>
    @endif

    {{-- ════ BS GROUP (Livewire mode) ════ --}}
    @if ($hasBs)
        <div class="flex gap-2"
             @if ($both && $mode === 'toggle') x-show="active === 'bs'" @endif>

            {{-- BS Year --}}
            <select aria-label="Year (BS)"
                    @if ($required && ! $both) required @endif
                    :value="bsY"
                    @change="setBsY($event.target.value)"
                    class="block w-28 rounded border border-border bg-surface px-2 py-2 text-sm text-text focus:border-brand-primary focus:outline-none focus:ring-1 focus:ring-brand-primary">
                <option value="">YY</option>
                <template x-for="y in bsYearOptions()" :key="y">
                    <option :value="y" :selected="bsY === y" x-text="y"></option>
                </template>
            </select>

            {{-- BS Month --}}
            <select aria-label="Month (BS)"
                    @if ($required && ! $both) required @endif
                    :value="bsM"
                    @change="setBsM($event.target.value)"
                    class="block flex-1 rounded border border-border bg-surface px-2 py-2 text-sm text-text focus:border-brand-primary focus:outline-none focus:ring-1 focus:ring-brand-primary">
                <option value="">MM</option>
                <template x-for="mo in bsMonths" :key="mo.value">
                    <option :value="mo.value" :selected="bsM === mo.value" x-text="mo.label"></option>
                </template>
            </select>

            {{-- BS Day --}}
            <select aria-label="Day (BS)"
                    @if ($required && ! $both) required @endif
                    :value="bsD"
                    @change="setBsD($event.target.value)"
                    class="block w-20 rounded border border-border bg-surface px-2 py-2 text-sm text-text focus:border-brand-primary focus:outline-none focus:ring-1 focus:ring-brand-primary">
                <option value="">DD</option>
                <template x-for="d in bsDayOptions()" :key="d">
                    <option :value="d" :selected="bsD === d" x-text="d"></option>
                </template>
            </select>
        </div>
    @endif
</div>

@else
{{-- ══════════════════════════════════════════════════════════════════════════
     PLAIN-POST MODE (wireModel === null) — exact same output as before.
══════════════════════════════════════════════════════════════════════════ --}}

{{-- BS calendar data injection (once per page; the partial guards against duplicates) --}}
@if ($hasBs)
    @include('components.forms._bs-calendar-data', ['locale' => $locale])
@endif

<div data-composite-date="{{ $name }}" class="space-y-2">
    {{-- Hidden: tracks which calendar is active on the client --}}
    <input type="hidden"
           name="{{ $name }}[calendar]"
           data-cd-calendar
           value="{{ $initialCalendar }}">

    {{-- Toggle switch (shown only when both calendars are allowed and mode=toggle) --}}
    @if ($both && $mode === 'toggle')
        <div class="flex gap-1" data-cd-toggle>
            <button type="button"
                    data-cd-toggle-btn="{{ CalendarSystem::AD }}"
                    class="px-3 py-1 text-xs font-semibold border transition-colors
                           {{ $initialCalendar === CalendarSystem::AD
                               ? 'border-brand-primary bg-brand-primary text-white'
                               : 'border-border bg-surface text-text hover:border-brand-primary hover:text-brand-primary' }}">
                AD
            </button>
            <button type="button"
                    data-cd-toggle-btn="{{ CalendarSystem::BS }}"
                    class="px-3 py-1 text-xs font-semibold border transition-colors
                           {{ $initialCalendar === CalendarSystem::BS
                               ? 'border-brand-primary bg-brand-primary text-white'
                               : 'border-border bg-surface text-text hover:border-brand-primary hover:text-brand-primary' }}">
                BS
            </button>
        </div>
    @endif

    {{-- ════ AD GROUP ════ --}}
    @if (in_array(CalendarSystem::AD, $allowed, true))
        @php
            $adHidden = $both && $mode === 'toggle' && $initialCalendar !== CalendarSystem::AD;
        @endphp
        <div data-cd-ad-group
             @if ($adHidden) style="display:none" @endif
             class="flex gap-2">

            {{-- AD Year (no name — JS keeps the hidden canonical in sync) --}}
            <select data-cd-ad-y
                    @if ($required && ! $both) required @endif
                    aria-label="Year (AD)"
                    class="block w-28 rounded border border-border bg-surface px-2 py-2 text-sm text-text focus:border-brand-primary focus:outline-none focus:ring-1 focus:ring-brand-primary">
                <option value="">YY</option>
                @for ($y = $adMaxYear; $y >= $adMinYear; $y--)
                    <option value="{{ $y }}" @if ($adYear === $y) selected @endif>{{ $y }}</option>
                @endfor
            </select>

            {{-- AD Month (no name) --}}
            <select data-cd-ad-m
                    @if ($required && ! $both) required @endif
                    aria-label="Month (AD)"
                    class="block flex-1 rounded border border-border bg-surface px-2 py-2 text-sm text-text focus:border-brand-primary focus:outline-none focus:ring-1 focus:ring-brand-primary">
                <option value="">MM</option>
                @foreach ($adMonths as $mo)
                    <option value="{{ $mo['value'] }}" @if ($adMonth === $mo['value']) selected @endif>
                        {{ $mo['label'] }}
                    </option>
                @endforeach
            </select>

            {{-- AD Day (no name) --}}
            <select data-cd-ad-d
                    @if ($required && ! $both) required @endif
                    aria-label="Day (AD)"
                    class="block w-20 rounded border border-border bg-surface px-2 py-2 text-sm text-text focus:border-brand-primary focus:outline-none focus:ring-1 focus:ring-brand-primary">
                <option value="">DD</option>
                @for ($d = 1; $d <= $adDaysInMonth; $d++)
                    <option value="{{ $d }}" @if ($adDay === $d) selected @endif>{{ $d }}</option>
                @endfor
            </select>

            {{-- Hidden canonical: submits as name[date] = 'YYYY-MM-DD' --}}
            <input type="hidden"
                   name="{{ $name }}[date]"
                   data-cd-ad-canonical
                   value="{{ $value ?? '' }}">
        </div>
    @endif

    {{-- ════ BS GROUP ════ --}}
    @if ($hasBs)
        @php
            $bsHidden = $both && $mode === 'toggle' && $initialCalendar !== CalendarSystem::BS;
        @endphp
        <div data-cd-bs-group
             @if ($bsHidden) style="display:none" @endif
             class="flex gap-2">

            {{-- BS Year (submits) --}}
            <select name="{{ $name }}[bs][y]"
                    data-cd-bs-y
                    @if ($required && ! $both) required @endif
                    aria-label="Year (BS)"
                    class="block w-28 rounded border border-border bg-surface px-2 py-2 text-sm text-text focus:border-brand-primary focus:outline-none focus:ring-1 focus:ring-brand-primary">
                <option value="">YY</option>
                @for ($y = $bsMax; $y >= $bsMin; $y--)
                    <option value="{{ $y }}" @if ($bsYear === $y) selected @endif>{{ $y }}</option>
                @endfor
            </select>

            {{-- BS Month (submits) --}}
            <select name="{{ $name }}[bs][m]"
                    data-cd-bs-m
                    @if ($required && ! $both) required @endif
                    aria-label="Month (BS)"
                    class="block flex-1 rounded border border-border bg-surface px-2 py-2 text-sm text-text focus:border-brand-primary focus:outline-none focus:ring-1 focus:ring-brand-primary">
                <option value="">MM</option>
                @foreach ($bsMonths as $mo)
                    <option value="{{ $mo['value'] }}" @if ($bsMonth === $mo['value']) selected @endif>
                        {{ $mo['label'] }}
                    </option>
                @endforeach
            </select>

            {{-- BS Day (submits) --}}
            <select name="{{ $name }}[bs][d]"
                    data-cd-bs-d
                    @if ($required && ! $both) required @endif
                    aria-label="Day (BS)"
                    class="block w-20 rounded border border-border bg-surface px-2 py-2 text-sm text-text focus:border-brand-primary focus:outline-none focus:ring-1 focus:ring-brand-primary">
                <option value="">DD</option>
                @for ($d = 1; $d <= $bsDaysInMonth; $d++)
                    <option value="{{ $d }}" @if ($bsDay === $d) selected @endif>{{ $d }}</option>
                @endfor
            </select>
        </div>
    @endif

    {{--
        Side-by-side: both groups are visible at once. No live JS cross-fill
        is implemented here — pure JS has no AD↔BS converter (only month
        lengths are injected). The server canonicalizes on submit regardless.
        Live cross-fill is a follow-up requiring a /calendar/convert endpoint.
    --}}
</div>
@endif
