<?php

namespace App\Support\Adr;

use App\Models\AdrReportCounter;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;

class TrackingId
{
    public function next(): string
    {
        $year = Carbon::now()->year;

        $seq = DB::transaction(function () use ($year) {
            $counter = AdrReportCounter::lockForUpdate()->find($year);

            if ($counter === null) {
                AdrReportCounter::create(['year' => $year, 'last_seq' => 1]);
                return 1;
            }

            $counter->last_seq = $counter->last_seq + 1;
            $counter->save();
            return $counter->last_seq;
        });

        return sprintf('ADR-%d-%06d', $year, $seq);
    }
}
