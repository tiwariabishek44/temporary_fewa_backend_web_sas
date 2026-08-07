<?php

namespace App\Http\Requests\Api\V1\Availability;

use App\Http\Requests\Api\BaseApiRequest;
use App\Models\AvailabilityNetwork;
use App\Support\Availability\AvailabilityAnswerValidator;

/**
 * Validates an owner's `{ available, custom_fields }` submission for one
 * AvailabilityNetwork (POST `/api/v1/me/availability/{network}`).
 *
 * The `{network:slug}` route binding resolves before this request's rules()
 * runs (SubstituteBindings executes ahead of controller-method dependency
 * resolution), so `$this->route('network')` is already the AvailabilityNetwork
 * model — used to compile the dynamic `custom_fields.<key>` rules via
 * AvailabilityAnswerValidator, exactly like the Livewire panel's ->validate()
 * call in [NetworksPanel.php](app/Livewire/User/Availability/NetworksPanel.php).
 */
class StoreMyAvailabilityRequest extends BaseApiRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        /** @var AvailabilityNetwork $network */
        $network = $this->route('network');

        return array_merge(
            ['available' => ['required', 'boolean']],
            (new AvailabilityAnswerValidator)->rules($network),
        );
    }
}
