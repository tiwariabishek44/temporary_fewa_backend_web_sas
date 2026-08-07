<?php

namespace App\Livewire\Admin\Cms;

use App\Models\Event;
use App\Support\Permissions\PermissionHelper;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Carbon;
use Livewire\Component;

class EventCalendar extends Component
{
    public int $year;

    public int $month;

    public function mount(): void
    {
        abort_unless(PermissionHelper::adminCan(auth('admin')->user(), 'cms.events.manage'), 403);

        $this->year = (int) now()->year;
        $this->month = (int) now()->month;
    }

    public function previousMonth(): void
    {
        $date = Carbon::create($this->year, $this->month, 1)->subMonth();
        $this->year = $date->year;
        $this->month = $date->month;
    }

    public function nextMonth(): void
    {
        $date = Carbon::create($this->year, $this->month, 1)->addMonth();
        $this->year = $date->year;
        $this->month = $date->month;
    }

    public function goToToday(): void
    {
        $this->year = (int) now()->year;
        $this->month = (int) now()->month;
    }

    public function render(): View
    {
        $startOfMonth = Carbon::create($this->year, $this->month, 1)->startOfDay();
        $endOfMonth = $startOfMonth->copy()->endOfMonth()->endOfDay();

        // Extend range to cover the full calendar grid (includes trailing/leading days)
        $calendarStart = $startOfMonth->copy()->startOfWeek(Carbon::SUNDAY);
        $calendarEnd = $endOfMonth->copy()->endOfWeek(Carbon::SATURDAY);

        $events = Event::query()
            ->where(function ($query) use ($calendarStart, $calendarEnd) {
                $query->whereBetween('starts_at', [$calendarStart, $calendarEnd])
                    ->orWhere(function ($q) use ($calendarStart, $calendarEnd) {
                        $q->where('starts_at', '<=', $calendarEnd)
                            ->where('ends_at', '>=', $calendarStart);
                    });
            })
            ->orderBy('starts_at')
            ->get();

        // Group events by date
        $eventsByDate = [];
        foreach ($events as $event) {
            $eventStart = $event->starts_at->copy()->startOfDay();
            $eventEnd = $event->ends_at ? $event->ends_at->copy()->startOfDay() : $eventStart;

            $current = $eventStart->copy();
            while ($current->lte($eventEnd)) {
                $key = $current->format('Y-m-d');
                $eventsByDate[$key][] = $event;
                $current->addDay();
            }
        }

        // Build calendar weeks
        $weeks = [];
        $current = $calendarStart->copy();
        while ($current->lte($calendarEnd)) {
            $week = [];
            for ($i = 0; $i < 7; $i++) {
                $week[] = $current->copy();
                $current->addDay();
            }
            $weeks[] = $week;
        }

        $monthLabel = $startOfMonth->translatedFormat('F Y');

        return view('livewire.admin.cms.event-calendar', [
            'weeks' => $weeks,
            'eventsByDate' => $eventsByDate,
            'monthLabel' => $monthLabel,
            'startOfMonth' => $startOfMonth,
        ]);
    }
}
