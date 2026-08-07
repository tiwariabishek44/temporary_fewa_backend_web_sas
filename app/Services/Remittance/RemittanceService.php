<?php

namespace App\Services\Remittance;

use App\Models\RemittanceEntry;
use App\Models\RemittanceFieldDefinition;
use App\Models\RemittancePage;
use App\Support\Forms\DateFieldCalendarConfig;
use App\Support\Forms\DateFieldSubmissionHandler;
use Illuminate\Validation\ValidationException;

class RemittanceService
{
    public function __construct(private RemittanceFieldValidator $validator = new RemittanceFieldValidator) {}

    /**
     * Validation rules for entry-scope custom fields.
     *
     * @return array<string, array<int,string>>
     */
    public function entryRules(): array
    {
        return $this->validator->rulesFor('entry');
    }

    /**
     * Validation rules for page-scope custom fields.
     *
     * @return array<string, array<int,string>>
     */
    public function pageRules(): array
    {
        return $this->validator->rulesFor('page');
    }

    public function saveEntry(array $input, ?RemittanceEntry $entry = null): RemittanceEntry
    {
        $entry ??= new RemittanceEntry;

        $entry->custom_fields = $this->clean($input['custom_fields'] ?? [], 'entry');
        $entry->is_active = $input['is_active'] ?? $entry->is_active ?? true;
        if (array_key_exists('sort_order', $input)) {
            $entry->sort_order = (int) $input['sort_order'];
        }
        $entry->save();

        return $entry;
    }

    public function savePage(array $input, ?RemittancePage $page = null): RemittancePage
    {
        $page ??= RemittancePage::singleton();

        $page->custom_fields = $this->clean($input['custom_fields'] ?? [], 'page');
        $page->save();

        return $page;
    }

    /**
     * Coerce + filter a custom_fields payload against the field definitions of
     * a given scope. Unknown keys are dropped; date fields go through the
     * structured AD/BS handler.
     *
     * @return array<string, mixed>
     */
    private function clean(array $customFields, string $scope): array
    {
        $defs = RemittanceFieldDefinition::query()->where('scope', $scope)->get()->keyBy('key');
        $default = DateFieldCalendarConfig::fromSettings()->defaultCalendar;
        $handler = app(DateFieldSubmissionHandler::class);

        $clean = [];
        foreach ($customFields as $key => $value) {
            if (! $defs->has($key)) {
                continue; // never trust the client: drop values with no matching definition
            }
            $def = $defs->get($key);

            if ($def->type === 'date') {
                $r = $handler->process(
                    $key,
                    (array) ($def->allowed_calendars ?? []),
                    $default,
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
                $clean[$key] = $this->coerce($def->type, $value);
            }
        }

        return $clean;
    }

    private function coerce(string $type, mixed $value): mixed
    {
        return match ($type) {
            'number' => $value === null || $value === '' ? null : (float) $value,
            'boolean' => (bool) $value,
            'multiselect' => array_values(array_filter((array) $value, fn ($v) => $v !== null && $v !== '')),
            // url, color, image (path string) and text/textarea all trim.
            default => is_string($value) ? trim($value) : $value,
        };
    }
}
