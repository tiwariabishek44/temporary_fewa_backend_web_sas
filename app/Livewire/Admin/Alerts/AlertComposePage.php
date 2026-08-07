<?php

namespace App\Livewire\Admin\Alerts;

use App\Livewire\Concerns\InteractsWithToasts;
use App\Models\AdminUser;
use App\Models\Alert;
use App\Services\Alerts\AlertPublisher;
use App\Services\Alerts\AlertSettings;
use App\Support\Modules\AlertCategoryCatalog;
use App\Support\Settings\Settings;
use Illuminate\Contracts\View\View;
use Livewire\Component;

/**
 * Admin-authored alert composer.
 *
 * Single-tenant version: one alert is created per publish action,
 * dispatched to all members via the alerts_all FCM topic.
 */
class AlertComposePage extends Component
{
    use InteractsWithToasts;

    public string $category = AlertCategoryCatalog::KEY_THEFT;

    public string $severity = Alert::SEVERITY_ALERT;

    public string $titleEn = '';

    public string $titleNe = '';

    public string $bodyEn = '';

    public string $bodyNe = '';

    // Layer B/C (dynamic i18n): the KO slot. Rendered/validated only when 'ko'
    // is an ACTIVE registry language (Settings::supportedLocales()); values
    // persist into the canonical `title`/`body` JSON columns and surface via the
    // `title_ko`/`body_ko` generated columns.
    public ?string $titleKo = null;

    public ?string $bodyKo = null;

    public bool $koActive = false;

    public ?float $latitude = null;

    public ?float $longitude = null;

    public ?string $addressText = null;

    public bool $showPhone = false;

    public ?string $contactPhone = null;

    public function mount(): void
    {
        $this->koActive = in_array('ko', Settings::supportedLocales(), true);
    }

    public function publish(AlertPublisher $publisher): void
    {
        /** @var AdminUser|null $admin */
        $admin = auth('admin')->user();
        if (! $admin instanceof AdminUser) {
            $this->toastError('You must be signed in to publish.');

            return;
        }

        $rules = [
            'category' => ['required', 'in:'.implode(',', AlertCategoryCatalog::KEYS)],
            'severity' => ['required', 'in:'.implode(',', Alert::SEVERITIES)],
            'titleEn' => ['required', 'string', 'max:'.AlertSettings::titleMaxLength()],
            'titleNe' => ['required', 'string', 'max:'.AlertSettings::titleMaxLength()],
            'bodyEn' => ['required', 'string', 'max:'.AlertSettings::bodyMaxLength()],
            'bodyNe' => ['required', 'string', 'max:'.AlertSettings::bodyMaxLength()],
            'latitude' => ['nullable', 'numeric', 'between:-90,90'],
            'longitude' => ['nullable', 'numeric', 'between:-180,180'],
            'addressText' => ['nullable', 'string', 'max:255'],
            'showPhone' => ['boolean'],
            'contactPhone' => ['nullable', 'string', 'max:32'],
        ];

        // KO is always optional (only en/ne are required); rules exist only when
        // the language is active so an inactive KO input can never fail.
        if ($this->koActive) {
            $rules['titleKo'] = ['nullable', 'string', 'max:'.AlertSettings::titleMaxLength()];
            $rules['bodyKo'] = ['nullable', 'string', 'max:'.AlertSettings::bodyMaxLength()];
        }

        $this->validate($rules);

        // Layer B (dynamic i18n): write the canonical `title`/`body` JSON maps.
        // The `_en`/`_ne`/`_ko` columns are STORED generated (read-only). This is
        // a create-only composer, so there is no prior KO value to preserve.
        $titleKo = $this->koActive ? $this->titleKo : null;
        $bodyKo = $this->koActive ? $this->bodyKo : null;

        $alert = Alert::create([
            'posted_by_admin_user_id' => (int) $admin->id,
            'category' => $this->category,
            'severity' => $this->severity,
            'status' => Alert::STATUS_PENDING,
            'title' => ['en' => $this->titleEn, 'ne' => $this->titleNe, 'ko' => $titleKo],
            'body' => ['en' => $this->bodyEn, 'ne' => $this->bodyNe, 'ko' => $bodyKo],
            'latitude' => $this->latitude,
            'longitude' => $this->longitude,
            'address_text' => $this->addressText,
            'show_phone' => $this->showPhone,
            'contact_phone' => $this->showPhone ? ($this->contactPhone ?? null) : null,
        ]);

        $publisher->publish($alert, actorAdminUserId: (int) $admin->id);

        $this->toastSuccess('Alert published and broadcasted.');

        $this->reset(['titleEn', 'titleNe', 'titleKo', 'bodyEn', 'bodyNe', 'bodyKo', 'addressText', 'contactPhone']);
    }

    public function render(): View
    {
        return view('livewire.admin.alerts.alert-compose-page', [
            'categories' => AlertCategoryCatalog::catalog(),
        ])->layout('layouts.dashboard');
    }
}
