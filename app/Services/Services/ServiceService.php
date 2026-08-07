<?php

namespace App\Services\Services;

use App\Models\Service;
use App\Models\ServiceFieldDefinition;
use App\Support\Forms\DateFieldCalendarConfig;
use App\Support\Forms\DateFieldSubmissionHandler;
use Illuminate\Validation\ValidationException;

class ServiceService
{
    public function __construct(private ServiceFieldValidator $validator = new ServiceFieldValidator) {}

    /** @return array<string, array<int,string>> */
    public function rules(): array
    {
        return array_merge(
            ['service_category_id' => ['nullable', 'integer', 'exists:service_categories,id']],
            $this->validator->rulesFor(),
        );
    }

    public function save(array $input, ?Service $service = null): Service
    {
        $service ??= new Service;
        $service->service_category_id = $input['service_category_id'] ?? null;

        $defs = ServiceFieldDefinition::query()->get()->keyBy('key');
        $default = DateFieldCalendarConfig::fromSettings()->defaultCalendar;
        $handler = app(DateFieldSubmissionHandler::class);

        $clean = [];
        foreach (($input['custom_fields'] ?? []) as $key => $value) {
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
        $service->custom_fields = $clean;
        $service->is_active = $input['is_active'] ?? $service->is_active ?? true;
        $service->save();

        return $service;
    }

    private function coerce(string $type, mixed $value): mixed
    {
        return match ($type) {
            'number' => $value === null || $value === '' ? null : (float) $value,
            'boolean' => (bool) $value,
            'multiselect' => array_values(array_filter((array) $value, fn ($v) => $v !== null && $v !== '')),
            default => is_string($value) ? trim($value) : $value,
        };
    }
}
