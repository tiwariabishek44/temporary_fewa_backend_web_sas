@php($formattedTimestamp = $timestamp instanceof \Carbon\CarbonInterface ? $timestamp->toDayDateTimeString() : (string) $timestamp)

<p>{{ __('settings.integrations.mail.intro', ['app' => $appName]) }}</p>

<p>{{ __('settings.integrations.mail.timestamp', ['timestamp' => $formattedTimestamp]) }}</p>
