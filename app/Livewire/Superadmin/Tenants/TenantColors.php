<?php

namespace App\Livewire\Superadmin\Tenants;

use App\Models\AppSetting;
use App\Models\Tenant;
use App\Support\Settings\Settings;
use App\Support\Theme\ColorPalette;
use App\Support\Theme\PageSectionLayout;
use App\Support\Theme\Theme;
use Illuminate\View\View;
use Livewire\Component;

/**
 * Superadmin per-tenant Colors editor (separate from the Theme tab). Edits the
 * tenant's global color overrides (theme.color_overrides) and per-section color
 * schemes (theme.sections.{page}). Lazy-loaded: mount() is cheap; loadColorsTab()
 * does the cross-DB read inside $tenant->run() (called via wire:init).
 *
 * theme_settings.updated_by FKs admin_users (tenant); a superadmin has no such
 * row, so all tenant theme writes pass updated_by = null.
 */
class TenantColors extends Component
{
    public Tenant $tenant;

    public string $page = 'home';

    public string $basePalette = '';

    /** @var array<string, string> token => hex */
    public array $overrides = [];

    /** @var array<int, array<string, mixed>> editorRows incl color_scheme/colors */
    public array $sectionRows = [];

    public bool $loaded = false;

    /** @var array<string, array<string, mixed>> */
    public array $palettes = [];

    /** @var array<int, string> */
    public array $editableTokens = [];

    /** @var array<int, string> */
    public array $schemes = [];

    public function mount(): void
    {
        $this->palettes = ColorPalette::all();
        $this->editableTokens = ColorPalette::EDITABLE_TOKENS;
        $this->schemes = PageSectionLayout::colorSchemes();
    }

    public function loadColorsTab(): void
    {
        [$palette, $overrides, $rows] = $this->tenant->run(fn (): array => [
            Theme::selectedPalette(),
            Theme::colorOverrides(),
            PageSectionLayout::editorRows($this->page, Settings::getArray("theme.sections.{$this->page}", [])),
        ]);

        $this->basePalette = $palette;
        $this->overrides = $overrides;
        $this->sectionRows = $rows;
        $this->loaded = true;
    }

    public function switchPage(string $page): void
    {
        if (! in_array($page, ['home', 'about'], true)) {
            return;
        }
        $this->page = $page;
        $this->loadColorsTab();
    }

    public function setToken(string $token, string $hex): void
    {
        if (! in_array($token, ColorPalette::EDITABLE_TOKENS, true) || ! ColorPalette::isValidHex($hex)) {
            return;
        }
        $this->overrides[$token] = $hex;
    }

    public function resetToken(string $token): void
    {
        unset($this->overrides[$token]);
    }

    public function resetAllOverrides(): void
    {
        $this->overrides = [];
    }

    public function setSectionScheme(int $index, string $scheme): void
    {
        if (! isset($this->sectionRows[$index]) || ! in_array($scheme, PageSectionLayout::colorSchemes(), true)) {
            return;
        }
        $this->sectionRows[$index]['color_scheme'] = $scheme;
        if ($scheme !== 'custom') {
            $this->sectionRows[$index]['colors'] = [];
        }
    }

    public function setSectionColor(int $index, string $token, string $hex): void
    {
        if (! isset($this->sectionRows[$index])) {
            return;
        }
        if (! in_array($token, ColorPalette::EDITABLE_TOKENS, true) || ! ColorPalette::isValidHex($hex)) {
            return;
        }
        $this->sectionRows[$index]['color_scheme'] = 'custom';
        $this->sectionRows[$index]['colors'][$token] = $hex;
    }

    public function selectBasePalette(string $slug): void
    {
        if (! ColorPalette::get($slug)) {
            return; // unknown — noop (before any tenant-DB call)
        }
        // Keep overrides on top of the new preset (do not clear $this->overrides).
        $this->tenant->run(fn () => Theme::selectPalette($slug));
        $this->basePalette = $slug;
    }

    public function saveOverrides(): void
    {
        $clean = ColorPalette::sanitize($this->overrides);
        $this->tenant->run(fn () => Theme::saveColorOverrides($clean));
        $this->overrides = $clean;
        session()->flash('colors_status', 'Global colors saved.');
    }

    public function saveSectionColors(): void
    {
        $page = $this->page;
        $colorByKey = [];
        foreach ($this->sectionRows as $row) {
            $colorByKey[$row['key']] = [
                'color_scheme' => $row['color_scheme'] ?? 'inherit',
                'colors' => ColorPalette::sanitize($row['colors'] ?? []),
            ];
        }

        $this->tenant->run(function () use ($page, $colorByKey): void {
            $overlay = PageSectionLayout::mergeColorOverlay(
                Settings::getArray("theme.sections.{$page}", []),
                $colorByKey
            );
            AppSetting::updateValue("theme.sections.{$page}", ['value_json' => $overlay]);
            Settings::flushCache();
        });

        session()->flash('colors_status', 'Section colors saved.');
    }

    public function render(): View
    {
        return view('livewire.superadmin.tenants.tenant-colors');
    }
}
