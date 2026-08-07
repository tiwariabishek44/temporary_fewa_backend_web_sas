<?php

namespace App\Http\Resources;

use App\Support\Forms\CalendarSystem;
use App\Support\Forms\DateFieldCalendarConfig;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class ProfessionalCategoryResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $cfg = DateFieldCalendarConfig::fromSettings();

        return [
            'id' => $this->id,
            'key' => $this->key,
            'name_en' => $this->name_en,
            'name_ne' => $this->name_ne,
            'description_en' => $this->description_en,
            'description_ne' => $this->description_ne,
            'default_calendar' => $cfg->defaultCalendar,
            'both_render_mode' => $cfg->bothRenderMode,
            'fields' => $this->whenLoaded('fieldDefinitions', fn () =>
                $this->fieldDefinitions->where('public_visible', true)->values()->map(fn ($f) => [
                    'key' => $f->key,
                    'label_en' => $f->label_en,
                    'label_ne' => $f->label_ne,
                    'type' => $f->type,
                    'options' => $f->options,
                    'required' => $f->required,
                    ...($f->type === 'date' ? [
                        'allowed_calendars' => CalendarSystem::normalize($f->allowed_calendars, $cfg->defaultCalendar),
                    ] : []),
                ])->all()
            ),
        ];
    }
}
