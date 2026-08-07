<?php

namespace App\Http\Requests\Marketing;

use App\Models\Plan;
use App\Services\Signup\SubdomainReservation;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class StoreSignupRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'organization_name' => ['required', 'string', 'max:255'],
            'admin_name' => ['required', 'string', 'max:255'],
            'admin_email' => ['required', 'email:rfc', 'max:255'],
            'admin_phone' => ['nullable', 'string', 'max:32'],
            'chosen_subdomain' => ['required', 'string', 'max:40'],
            'chosen_plan_id' => [
                'nullable',
                Rule::exists('central.plans', 'id')->where(fn ($q) => $q
                    ->where('is_active', true)
                    ->where('is_public', true)),
            ],
            'locale' => ['nullable', Rule::in(['en', 'ne'])],
            'terms_accepted' => ['accepted'],
        ];
    }

    public function messages(): array
    {
        return [
            'terms_accepted.accepted' => __('You must accept the terms to continue.'),
            'chosen_plan_id.exists' => __('That plan is no longer available.'),
        ];
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $v) {
            $candidate = strtolower((string) $this->input('chosen_subdomain'));
            $reservation = app(SubdomainReservation::class);

            $message = match ($reservation->status($candidate)) {
                SubdomainReservation::AVAILABLE => null,
                SubdomainReservation::INVALID => __('Use 3–40 lowercase letters, digits, or hyphens.'),
                SubdomainReservation::RESERVED => __('That name is reserved. Please choose another.'),
                SubdomainReservation::TAKEN => __('That subdomain is already in use.'),
                SubdomainReservation::HELD => __('Someone else is currently signing up with that name. Try another.'),
            };

            if ($message !== null) {
                $v->errors()->add('chosen_subdomain', $message);
            }
        });
    }

    public function resolvedPlan(): ?Plan
    {
        $id = $this->input('chosen_plan_id');
        if ($id === null || $id === '') {
            return null;
        }

        return Plan::query()->public()->find((int) $id);
    }

    public function normalizedSubdomain(): string
    {
        return strtolower(trim((string) $this->input('chosen_subdomain')));
    }

    public function resolvedLocale(): string
    {
        $locale = (string) $this->input('locale', app()->getLocale());

        return in_array($locale, ['en', 'ne'], true) ? $locale : 'en';
    }
}
