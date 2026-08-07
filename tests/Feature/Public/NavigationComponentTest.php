<?php

namespace Tests\Feature\Public;

use Tests\TestCase;

class NavigationComponentTest extends TestCase
{
    private function renderNavigation(array $overrides = []): string
    {
        $defaults = [
            'locale' => 'en',
            'supportedLocales' => ['en', 'ne'],
            'contactNumbers' => [],
            'supportEmail' => null,
            'socialLinks' => [],
            'topbarColor' => '#ffffff',
            'logoUrl' => '/logo.png',
            'orgName' => 'Fewa OMS',
            'navLinks' => [
                [
                    'label' => 'Newsroom',
                    'href' => '/news',
                    'active' => false,
                    'children' => [
                        ['label' => 'News', 'href' => '/news'],
                        ['label' => 'Notices', 'href' => '/notices'],
                    ],
                ],
                [
                    'label' => 'Members',
                    'href' => '/members',
                    'active' => false,
                ],
            ],
        ];

        return view('components.public.navigation', array_merge($defaults, $overrides))->render();
    }

    public function test_language_toggle_displays_locale_and_modal_attributes(): void
    {
        $html = $this->renderNavigation();

        $this->assertStringContainsString('data-language-open', $html);
        $this->assertStringContainsString('aria-expanded="false"', $html);
        $this->assertStringContainsString('EN', $html, 'Active locale code should be visible in the toggle button.');
    }

    public function test_newsroom_dropdown_includes_accessibility_and_data_attributes(): void
    {
        $html = $this->renderNavigation();

        $this->assertStringContainsString('data-nav-dropdown-root', $html);
        $this->assertStringContainsString('data-nav-dropdown-trigger', $html);
        $this->assertStringContainsString('data-nav-dropdown-panel', $html);
        $this->assertMatchesRegularExpression('/aria-controls="nav-dropdown-\d+"/', $html);
    }
}
