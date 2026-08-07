<?php

namespace App\Livewire\Admin\Settings;

use App\Livewire\Concerns\InteractsWithToasts;
use App\Models\ThemeSetting;
use App\Support\Theme\Theme;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Storage;
use Livewire\Component;
use Livewire\WithFileUploads;

class ThemeSettingsForm extends Component
{
    use InteractsWithToasts;
    use WithFileUploads;

    public string $iconStyle = 'outline';

    public $logoPrimary;

    public $favicon;

    public ?string $logoPrimaryPath = null;

    public ?string $faviconPath = null;

    /**
     * Numeric crop ratio (W/H) for the logo cropper, derived from the
     * superadmin-chosen `theme.logo.ratio`. Defaults to 2.0 (2:1).
     */
    public float $logoAspect = 2.0;

    // Navigation & Marquee
    // Display-only: navbar variant selection moved to the superadmin panel; the
    // tenant view renders this value read-only so admins can see the current layout.
    public string $navbarVariant = 'classic';

    public bool $marqueeEnabled = false;

    public string $marqueeBackgroundHex = '#C8102E';

    public string $marqueeTextHex = '#FFFFFF';

    public function mount(): void
    {
        $settings = ThemeSetting::query()->get()->keyBy('key');

        $this->iconStyle = optional($settings['icon.style'] ?? null)->value_string ?? $this->iconStyle;
        $this->logoPrimaryPath = optional($settings['theme.logo.primary_path'] ?? null)->value_string;
        $this->faviconPath = optional($settings['theme.logo.favicon_path'] ?? null)->value_string;

        // The crop shape follows the superadmin-selected logo ratio so the
        // uploaded logo matches the public navbar's rendered box.
        $this->logoAspect = Theme::logoAspectFloat(
            optional($settings['theme.logo.ratio'] ?? null)->value_string
        );

        // Navigation & Marquee
        $this->navbarVariant = optional($settings['theme.navbar_variant'] ?? null)->value_string ?? 'classic';
        $this->marqueeEnabled = (bool) (optional($settings['theme.marquee.enabled'] ?? null)->value_bool ?? false);
        $this->marqueeBackgroundHex = optional($settings['theme.marquee.background_hex'] ?? null)->value_string ?? '#C8102E';
        $this->marqueeTextHex = optional($settings['theme.marquee.text_hex'] ?? null)->value_string ?? '#FFFFFF';
    }

    public function save(): void
    {
        $validated = $this->validate([
            'iconStyle' => ['required', 'in:outline,filled'],
            'logoPrimary' => ['nullable', 'image', 'max:4096'],
            'favicon' => ['nullable', 'image', 'max:1024'],
            'marqueeEnabled' => ['boolean'],
            'marqueeBackgroundHex' => ['required', 'string', 'regex:/^#[0-9A-Fa-f]{3,8}$/'],
            'marqueeTextHex' => ['required', 'string', 'regex:/^#[0-9A-Fa-f]{3,8}$/'],
        ]);

        $this->persistSetting('icon.style', $validated['iconStyle']);

        if ($this->logoPrimary) {
            $this->logoPrimaryPath = $this->storeLogo($this->logoPrimary, 'primary');
            $this->persistSetting('theme.logo.primary_path', $this->logoPrimaryPath);
        }

        if ($this->favicon) {
            $this->faviconPath = $this->storeLogo($this->favicon, 'favicon');
            $this->persistSetting('theme.logo.favicon_path', $this->faviconPath);
        }

        ThemeSetting::query()->where('key', 'theme.logo.inverse_path')->delete();

        // Navigation & Marquee
        $this->persistSetting('theme.marquee.enabled', null, $validated['marqueeEnabled']);
        $this->persistSetting('theme.marquee.background_hex', $validated['marqueeBackgroundHex']);
        $this->persistSetting('theme.marquee.text_hex', $validated['marqueeTextHex']);

        Theme::clear();

        $this->toastSuccess(__('settings.theme.saved'));
    }

    private function persistSetting(string $key, ?string $valueString = null, ?bool $valueBool = null): void
    {
        ThemeSetting::query()->updateOrCreate(
            ['key' => $key],
            [
                'value_string' => $valueString,
                'value_bool' => $valueBool,
                'value_json' => null,
                'value_int' => null,
                'updated_by' => auth('admin')->id(),
            ]
        );
    }

    private function storeLogo($file, string $label): string
    {
        $path = $file->storeAs('themes', $label.'-'.time().'.'.$file->getClientOriginalExtension(), 'public');

        return Storage::disk('public')->url($path);
    }

    public function render(): View
    {
        return view('livewire.admin.settings.theme-settings-form')->layout('layouts.dashboard', [
            'title' => __('settings.theme.title'),
        ]);
    }
}
