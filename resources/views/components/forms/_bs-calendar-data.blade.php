{{--
    BS calendar data injection — emits a single <script type="application/json">
    block that composite-date.js reads at runtime for day-count pruning.

    Deduplicated: if the block is already present in the DOM (multiple date
    widgets on one page), the partial does nothing. The guard uses a data-
    attribute on the script tag so the server side can still emit multiple
    widgets; JS dedup happens on the client through the element ID.

    Usage: @include('components.forms._bs-calendar-data', ['locale' => $locale])
--}}
@once('bs-calendar-data')
@php
    $bsCalendarJson = json_encode(
        app(\App\Support\Calendar\NepaliCalendar::class)->calendarDataForJs($locale ?? app()->getLocale()),
        JSON_THROW_ON_ERROR | JSON_HEX_TAG | JSON_UNESCAPED_UNICODE,
    );
@endphp
<script type="application/json" id="bs-calendar-data">{!! $bsCalendarJson !!}</script>
@endonce
