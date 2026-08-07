<?php

namespace App\Support\Forms;

use App\Models\AppSetting;
use App\Support\Settings\Settings;

class DateFieldCalendarConfig
{
    public const DEFAULT_CALENDAR_KEY = 'date_fields.default_calendar';
    public const BOTH_RENDER_MODE_KEY = 'date_fields.both_render_mode';
    public const RENDER_MODES = ['toggle', 'side_by_side'];

    private function __construct(
        public readonly string $defaultCalendar,
        public readonly string $bothRenderMode,
    ) {}

    public static function coerce(mixed $default, mixed $mode): self
    {
        $default = in_array($default, CalendarSystem::ALL, true) ? $default : CalendarSystem::AD;
        $mode = in_array($mode, self::RENDER_MODES, true) ? $mode : 'toggle';

        return new self($default, $mode);
    }

    public static function fromSettings(): self
    {
        return self::coerce(
            Settings::get(self::DEFAULT_CALENDAR_KEY, CalendarSystem::AD),
            Settings::get(self::BOTH_RENDER_MODE_KEY, 'toggle'),
        );
    }

    public static function save(string $defaultCalendar, string $bothRenderMode): void
    {
        $c = self::coerce($defaultCalendar, $bothRenderMode);

        AppSetting::query()->updateOrCreate(
            ['key' => self::DEFAULT_CALENDAR_KEY],
            ['value_string' => $c->defaultCalendar],
        );
        AppSetting::query()->updateOrCreate(
            ['key' => self::BOTH_RENDER_MODE_KEY],
            ['value_string' => $c->bothRenderMode],
        );

        Settings::flushCache();
    }
}
