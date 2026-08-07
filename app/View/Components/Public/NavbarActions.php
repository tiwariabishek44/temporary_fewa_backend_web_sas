<?php

namespace App\View\Components\Public;

use App\Support\Theme\Theme;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\View\View;
use Illuminate\View\Component;

/**
 * Renders the public navbar's right-side action slot for a single variant
 * (classic | centered | compact | mobile | topbar).
 *
 * The slot has three mutually-exclusive modes, resolved here from per-tenant
 * theme settings and handed to the view as `$mode`:
 *
 *   - 'hours' — business-hours toggle is ON and at least one of open/close/days
 *      is set. Renders the opening window (🕐 9:00 AM – 5:00 PM) in the
 *      "Become Member" position and the working days (📅 Sun – Fri) in the
 *      "Login" position. Hours WIN over the CTA buttons when both are enabled.
 *   - 'cta'  — hours not shown and the CTA buttons are NOT hidden: the original
 *      Become Member + Login buttons (today's default behaviour).
 *   - 'none' — CTA buttons hidden and no hours: the slot renders nothing.
 *   - 'authed' — a member is signed in (live path only, non-'topbar' variants):
 *      the CTA slot becomes the profile dropdown (<x-public.profile-menu>).
 *
 * Resolution reads `Theme::get()`, which is tenant-scoped and cached. In the
 * LIVE public navbar tenancy is initialized, so the constructor self-resolves
 * via `resolveState()`. In the superadmin Menu-tab PREVIEW the partials render
 * on the central domain OUTSIDE any `$tenant->run()` scope, so `Theme::get()`
 * would hit the central cache and return defaults — there, the caller
 * (`TenantDetail::loadMenuPane()`) pre-resolves the state inside `$tenant->run()`
 * and passes it in via the `$resolved` constructor argument, which is then used
 * verbatim. `resolveState()` is the single source of truth for both paths.
 *
 * The language toggle is owned by each variant partial and is intentionally
 * untouched by this component in every mode.
 */
class NavbarActions extends Component
{
    /** Fixed week order: index 0 = Sunday … 6 = Saturday. */
    public const WEEK_ORDER = ['sun', 'mon', 'tue', 'wed', 'thu', 'fri', 'sat'];

    public string $mode = 'cta';

    /** Formatted opening window, e.g. "9:00 AM – 5:00 PM" (mode === 'hours'). */
    public string $hoursLabel = '';

    /** Formatted working days, e.g. "Sun – Fri" (mode === 'hours'). */
    public string $daysLabel = '';

    /** Signed-in member's first name (mode === 'authed'). */
    public string $userName = '';

    /** Signed-in member's avatar URL, or null for the fallback icon (mode === 'authed'). */
    public ?string $userAvatarUrl = null;

    /**
     * @param  string  $variant  classic | centered | compact | mobile | topbar.
     * @param  array{mode: string, hoursLabel: string, daysLabel: string}|null  $resolved
     *                                                                                     Pre-resolved slot state. When non-null it is used verbatim (the preview
     *                                                                                     path — tenancy is not initialized at render time). When null the
     *                                                                                     component self-resolves via Theme::get() (the live navbar path).
     */
    public function __construct(public string $variant = 'classic', ?array $resolved = null)
    {
        $state = $resolved ?? self::resolveState();

        $this->mode = $state['mode'];
        $this->hoursLabel = $state['hoursLabel'];
        $this->daysLabel = $state['daysLabel'];

        // Live path only ($resolved === null): a signed-in member turns the
        // CTA slot into the profile dropdown. Excludes the 'topbar' variant —
        // that instance's sole job is the business-hours display, which must
        // survive regardless of auth state (else the hours vanish for every
        // signed-in member). The superadmin Menu-tab preview passes $resolved
        // verbatim and is never treated as authed (central domain, no session).
        if ($resolved === null && $this->variant !== 'topbar') {
            $user = \Illuminate\Support\Facades\Auth::guard('web')->user();
            if ($user !== null) {
                $this->mode = 'authed';
                $this->userName = (string) \Illuminate\Support\Str::of($user->name)
                    ->before(' ')
                    ->whenEmpty(fn () => \Illuminate\Support\Str::of($user->name));
                $this->userAvatarUrl = $user->member?->profilePhotoUrl() ?? $user->profilePhotoUrl();
            }
        }
    }

    public function render(): View
    {
        return view('components.public.navbar-actions');
    }

    /**
     * Resolve the navbar-actions slot state from per-tenant theme settings.
     *
     * Single source of truth for the slot precedence (hours > cta > none) and
     * the formatted labels, shared by the live-navbar constructor and the
     * superadmin Menu-tab preview (which calls this INSIDE `$tenant->run()` so
     * `Theme::get()` reaches the tenant DB). Callers running outside tenant
     * context get the central/default values — exactly why the preview must
     * call this within the tenant scope, not at Blade render time.
     *
     * The optional `$locale` only affects the rendered day short-names; pass the
     * preview locale so the preview labels match the chosen language. When null,
     * the active app locale is used (the live-navbar default).
     *
     * @return array{mode: string, hoursLabel: string, daysLabel: string}
     */
    public static function resolveState(?string $locale = null): array
    {
        $hideCta = (bool) Theme::get('theme.cta_buttons.hidden', false);
        $hoursOn = (bool) Theme::get('theme.business_hours.enabled', false);

        $open = (string) Theme::get('theme.business_hours.open', '');
        $close = (string) Theme::get('theme.business_hours.close', '');
        $days = array_values(array_filter(
            explode(',', (string) Theme::get('theme.business_hours.days', '')),
            static fn (string $d): bool => $d !== '',
        ));

        $hasHoursData = $hoursOn && ($open !== '' || $close !== '' || $days !== []);

        if ($hasHoursData) {
            return [
                'mode' => 'hours',
                'hoursLabel' => self::formatTimeRange($open, $close),
                'daysLabel' => self::formatDayRange($days, $locale),
            ];
        }

        return [
            'mode' => $hideCta ? 'none' : 'cta',
            'hoursLabel' => '',
            'daysLabel' => '',
        ];
    }

    /**
     * Format an "HH:MM" 24-hour open/close pair into a numeric AM/PM window,
     * e.g. ("09:00", "17:00") → "9:00 AM – 5:00 PM". When only one side is set,
     * just that side renders. Unparseable times are skipped. Returns '' when
     * neither side parses.
     */
    public static function formatTimeRange(string $open, string $close): string
    {
        $from = self::formatTime($open);
        $to = self::formatTime($close);

        return match (true) {
            $from !== '' && $to !== '' => $from.' – '.$to,
            $from !== '' => $from,
            $to !== '' => $to,
            default => '',
        };
    }

    /**
     * Format a single "HH:MM" 24-hour string to a numeric AM/PM clock label
     * ("09:00" → "9:00 AM", "17:30" → "5:30 PM"). Returns '' for blank/invalid.
     */
    public static function formatTime(string $time): string
    {
        $time = trim($time);
        if (! preg_match('/^([01]?\d|2[0-3]):([0-5]\d)$/', $time)) {
            return '';
        }

        return CarbonImmutable::createFromFormat('H:i', $time)->format('g:i A');
    }

    /**
     * Render a set of working-day keys as a localized, condensed label.
     *
     * Days are normalised to fixed Sun→Sat week order, deduplicated, and split
     * into maximal contiguous runs. Each run of length ≥ 2 renders as a dash
     * range ("Sun – Fri"); singletons render alone; runs are joined with ", "
     * ("Sun, Tue, Thu"). There is no week wrap-around — see dayRangeGroups().
     * Short day labels come from `nav.public.hours.days.*`; `$locale` selects the
     * label language (null → active app locale).
     */
    public static function formatDayRange(array $dayKeys, ?string $locale = null): string
    {
        $groups = self::dayRangeGroups($dayKeys);

        $label = static fn (string $key): string => __('nav.public.hours.days.'.$key, [], $locale);

        $parts = array_map(static function (array $group) use ($label): string {
            [$start, $end] = $group;

            return $start === $end
                ? $label($start)
                : $label($start).' – '.$label($end);
        }, $groups);

        return implode(', ', $parts);
    }

    /**
     * Canonicalize an arbitrary list of day keys to fixed Sun → Sat order,
     * dropping unknown tokens and duplicates. Shared by the formatter and by
     * the superadmin save path so the stored CSV and the rendered label agree
     * on ordering.
     *
     * @param  array<int, string>  $dayKeys
     * @return array<int, string>
     */
    public static function canonicalDays(array $dayKeys): array
    {
        return array_values(array_filter(
            self::WEEK_ORDER,
            static fn (string $d): bool => in_array($d, $dayKeys, true),
        ));
    }

    /**
     * Locale-free grouping core for the day-range formatter.
     *
     * Cleans the input to known day keys (drops unknowns + duplicates), orders
     * them Sun→Sat, then collapses maximal contiguous runs. Each returned group
     * is [startKey, endKey]; a singleton has start === end. Saturday and Sunday
     * are NOT adjacent (no wrap-around), so e.g. ['fri','sat','sun'] yields
     * [['sun','sun'], ['fri','sat']].
     *
     * @param  array<int, string>  $dayKeys
     * @return array<int, array{0: string, 1: string}>
     */
    public static function dayRangeGroups(array $dayKeys): array
    {
        $indices = [];
        foreach ($dayKeys as $key) {
            $idx = array_search($key, self::WEEK_ORDER, true);
            if ($idx !== false) {
                $indices[$idx] = $idx;
            }
        }

        if ($indices === []) {
            return [];
        }

        ksort($indices);
        $indices = array_values($indices);

        $groups = [];
        $runStart = $indices[0];
        $prev = $indices[0];

        foreach (array_slice($indices, 1) as $idx) {
            if ($idx === $prev + 1) {
                $prev = $idx;

                continue;
            }

            $groups[] = [self::WEEK_ORDER[$runStart], self::WEEK_ORDER[$prev]];
            $runStart = $idx;
            $prev = $idx;
        }

        $groups[] = [self::WEEK_ORDER[$runStart], self::WEEK_ORDER[$prev]];

        return $groups;
    }
}
