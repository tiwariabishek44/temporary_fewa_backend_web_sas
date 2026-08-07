<?php

namespace App\Livewire\Concerns;

use App\Support\Forms\DateFieldCalendarConfig;
use App\Support\Forms\DateFieldSubmissionHandler;
use Illuminate\Support\Collection;
use Illuminate\Validation\ValidationException;

trait ProcessesCustomFieldDates
{
    /**
     * Process custom_fields for persistence: route date fields through the
     * DateFieldSubmissionHandler (AD canonical + optional __bs sibling),
     * keep all other fields unchanged, and skip keys with no matching definition.
     *
     * @param  Collection  $defsByKey  field definitions keyed by ->key (each has ->type, ->required, ->allowed_calendars)
     * @param  array  $customFields  submitted {key: value} (date values are the structured {calendar,date,bs})
     * @param  string  $tenantDefaultCalendar  the tenant's default calendar (e.g. 'ad' or 'bs')
     * @return array cleaned {key: AD-scalar | non-date-value, key__bs: triplet}
     *
     * @throws ValidationException
     */
    protected function processCustomFieldDates(Collection $defsByKey, array $customFields, string $tenantDefaultCalendar): array
    {
        $handler = app(DateFieldSubmissionHandler::class);

        $clean = [];
        foreach ($customFields as $key => $value) {
            if (! $defsByKey->has($key)) {
                continue;
            }
            $def = $defsByKey->get($key);

            if ($def->type === 'date') {
                // Normalize a legacy plain string (e.g. "2024-10-05" from the mobile
                // API) into the structured AD shape so the handler can process it
                // uniformly. The web composite always sends an array, so this branch
                // is a no-op for web callers — pure robustness for legacy/string clients.
                if (! is_array($value)) {
                    $value = ['calendar' => 'ad', 'date' => (string) $value];
                }

                $r = $handler->process(
                    $key,
                    (array) ($def->allowed_calendars ?? []),
                    $tenantDefaultCalendar,
                    (array) $value,
                );
                if ($r['error'] !== null) {
                    throw ValidationException::withMessages(["custom_fields.{$key}" => $r['error']]);
                }
                if ($def->required && ($r['values'][$key] ?? null) === null) {
                    throw ValidationException::withMessages([
                        "custom_fields.{$key}" => __('validation.required', ['attribute' => $key]),
                    ]);
                }
                $clean = array_merge($clean, $r['values']);
            } else {
                $clean[$key] = $value;
            }
        }

        return $clean;
    }
}
