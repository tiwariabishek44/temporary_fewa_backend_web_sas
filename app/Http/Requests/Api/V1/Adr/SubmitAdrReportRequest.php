<?php

namespace App\Http\Requests\Api\V1\Adr;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class SubmitAdrReportRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    public function rules(): array
    {
        $limits = config('adr.field_limits');
        $att = config('adr.attachments');

        $genderValues = array_column(config('adr.enums.gender'), 'value');
        $routeValues = array_column(config('adr.enums.route_of_administration'), 'value');
        $seriousnessValues = array_column(config('adr.enums.seriousness'), 'value');
        $outcomeValues = array_column(config('adr.enums.outcome'), 'value');

        return [
            'patient_initials' => ['required', 'string', 'max:'.$limits['patient_initials_max']],
            'patient_age' => ['required', 'integer', 'between:'.$limits['patient_age_min'].','.$limits['patient_age_max']],
            'patient_gender' => ['required', Rule::in($genderValues)],
            'patient_weight_kg' => ['nullable', 'numeric', 'between:'.$limits['patient_weight_min'].','.$limits['patient_weight_max']],

            'drug_name' => ['required', 'string', 'max:'.$limits['drug_name_max']],
            'drug_strength_dose' => ['nullable', 'string', 'max:'.$limits['drug_strength_dose_max']],
            'drug_route' => ['nullable', Rule::in($routeValues)],
            'therapy_from' => ['nullable', 'date_format:Y-m-d'],
            'therapy_to' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:therapy_from'],

            'reaction_description' => ['required', 'string', 'max:'.$limits['reaction_description_max']],
            'reaction_onset_date' => ['nullable', 'date_format:Y-m-d'],
            'seriousness' => ['required', Rule::in($seriousnessValues)],
            'outcome' => ['nullable', Rule::in($outcomeValues)],

            'other_medicines' => ['nullable', 'string', 'max:'.$limits['other_medicines_max']],
            'medical_history' => ['nullable', 'string', 'max:'.$limits['medical_history_max']],
            'other_comments' => ['nullable', 'string', 'max:'.$limits['other_comments_max']],

            'medicine_id' => ['nullable', 'integer', 'exists:medicines,id'],

            'attachments' => ['nullable', 'array', 'max:'.$att['max_count']],
            'attachments.*' => [
                'file',
                'max:'.$att['max_size_kb'],
                'mimetypes:'.implode(',', $att['allowed_mimes']),
            ],
        ];
    }
}
