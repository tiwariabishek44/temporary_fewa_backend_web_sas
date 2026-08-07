<?php

namespace App\Support\Forms;

use App\Support\Calendar\NepaliCalendar;

class DateFieldSubmissionHandler
{
    public function __construct(private readonly NepaliCalendar $cal) {}

    public static function siblingKey(string $key): string
    {
        return "{$key}__bs";
    }

    /**
     * Decide which calendar's sub-group the submission actually carries data in.
     *
     * The client widget (<x-forms.composite-date>) tags its value with a
     * 'calendar' flag, but a user can populate a calendar sub-group WITHOUT the
     * flag following it — most notably in the `side_by_side` render mode, where
     * an AD group and a BS group are shown at once and neither the toggle nor
     * switchCalendar() ever runs, so the flag keeps reading the tenant-default
     * calendar while the date the user actually typed lives in the OTHER group.
     * The handler then canonicalised the empty flagged side and the value came
     * back null — surfaced to the user as "… is required" for a field they had
     * visibly filled (owner-reported on the admin Add-Member form for the
     * rolpali tenant's `date_of_birth` field).
     *
     * Resolution: trust the flagged calendar when it is allowed AND populated;
     * otherwise adopt whichever ALLOWED calendar the user actually filled. This
     * never switches to a calendar the field disallows (the allowed-check below
     * still rejects that), and never rescues a genuinely empty value (both sides
     * empty ⇒ the flag is kept and the required-check still fires). So no valid
     * submission changes outcome — only previously-misread filled dates recover.
     *
     * @param  array<int,string>  $allowed  non-empty ordered subset of CalendarSystem::ALL
     * @param  array<string,mixed>  $input
     */
    private function resolveCalendar(array $allowed, array $input): string
    {
        $flagged = $input['calendar'] ?? $allowed[0];

        $adFilled = trim((string) ($input['date'] ?? '')) !== '';

        $bs = is_array($input['bs'] ?? null) ? $input['bs'] : [];
        $bsFilled = (int) ($bs['y'] ?? 0) !== 0
            || (int) ($bs['m'] ?? 0) !== 0
            || (int) ($bs['d'] ?? 0) !== 0;

        $flaggedFilled = $flagged === CalendarSystem::BS ? $bsFilled : $adFilled;

        // Flag is usable as-is when it's allowed and actually carries data.
        if (in_array($flagged, $allowed, true) && $flaggedFilled) {
            return $flagged;
        }

        // Otherwise adopt the single ALLOWED calendar the user populated.
        $filledAllowed = [];
        if ($adFilled && in_array(CalendarSystem::AD, $allowed, true)) {
            $filledAllowed[] = CalendarSystem::AD;
        }
        if ($bsFilled && in_array(CalendarSystem::BS, $allowed, true)) {
            $filledAllowed[] = CalendarSystem::BS;
        }

        if (count($filledAllowed) === 1) {
            return $filledAllowed[0];
        }

        // Genuinely empty, or ambiguous (both sides filled): keep the flag and
        // let the allowed-check / required-check decide exactly as before.
        return $flagged;
    }

    /**
     * @param array<int,string> $allowedCalendars
     * @return array{values: array<string,mixed>, error: ?string}
     */
    public function process(string $key, array $allowedCalendars, string $tenantDefault, array $input): array
    {
        $allowed = CalendarSystem::normalize($allowedCalendars, $tenantDefault);
        $calendar = $this->resolveCalendar($allowed, $input);

        if (! in_array($calendar, $allowed, true)) {
            return ['values' => [], 'error' => "Calendar '{$calendar}' is not allowed for this field."];
        }

        if ($calendar === CalendarSystem::BS) {
            $bs = $input['bs'] ?? [];
            $y = (int) ($bs['y'] ?? 0);
            $m = (int) ($bs['m'] ?? 0);
            $d = (int) ($bs['d'] ?? 0);

            if ($y === 0 && $m === 0 && $d === 0) {
                return ['values' => [$key => null], 'error' => null];
            }
            if (! $this->cal->isValid($y, $m, $d)) {
                return ['values' => [], 'error' => 'Invalid Bikram Sambat date.'];
            }

            $ad = $this->cal->toAd($y, $m, $d);

            return [
                'values' => [
                    $key => $ad->format('Y-m-d'),
                    self::siblingKey($key) => ['y' => $y, 'm' => $m, 'd' => $d],
                ],
                'error' => null,
            ];
        }

        // AD
        $raw = trim((string) ($input['date'] ?? ''));
        if ($raw === '') {
            return ['values' => [$key => null], 'error' => null];
        }

        if (! preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $raw, $parts)) {
            return ['values' => [], 'error' => 'Invalid date.'];
        }

        $year = (int) $parts[1];
        $month = (int) $parts[2];
        $day = (int) $parts[3];
        if (! checkdate($month, $day, $year)) {
            return ['values' => [], 'error' => 'Invalid date.'];
        }

        return ['values' => [$key => sprintf('%04d-%02d-%02d', $year, $month, $day)], 'error' => null];
    }
}
