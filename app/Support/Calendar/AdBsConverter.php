<?php

namespace App\Support\Calendar;

use Carbon\Carbon;
use Proshore\NepaliDate\NepaliDateConverter;

class AdBsConverter
{
    protected NepaliDateConverter $converter;

    public function __construct(?NepaliDateConverter $converter = null)
    {
        $this->converter = $converter ?? NepaliDateConverter::make();
    }

    public static function make(): self
    {
        return new self;
    }

    public function toBsDate(Carbon $date): ?array
    {
        $bs = $this->converter->getBSbyAD((int) $date->year, (int) $date->month, (int) $date->day);

        return $bs ? [
            'year' => $bs['year'],
            'month' => $bs['month'],
            'day' => $bs['date'],
        ] : null;
    }

    public function toBsFormatted(Carbon $date): ?string
    {
        return $this->converter->toBSFormattedDate($date);
    }

    public function toAdDate(int $year, int $month, int $day): ?Carbon
    {
        return $this->converter->toAD($year, $month, $day);
    }
}
