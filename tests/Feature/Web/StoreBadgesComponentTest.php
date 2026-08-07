<?php

namespace Tests\Feature\Web;

use Tests\TestCase;

/**
 * The <x-public.store-badges> component is the single source of truth for the
 * download buttons across every mobile_app variant. It must render ONLY the
 * buttons whose URL prop is set, and support the optional primary CTA.
 */
class StoreBadgesComponentTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        app()->setLocale('en');
    }

    public function test_renders_app_store_button_only_when_ios_set(): void
    {
        $html = $this->blade('<x-public.store-badges :ios="$ios" />', ['ios' => 'https://apps.apple.com/app']);

        $html->assertSee('App Store');
        $html->assertDontSee('Google Play');
        $html->assertDontSee('Download APK');
    }

    public function test_renders_play_button_only_when_android_set(): void
    {
        $html = $this->blade('<x-public.store-badges :android="$android" />', ['android' => 'https://play.google.com/app']);

        $html->assertSee('Google Play');
        $html->assertDontSee('App Store');
        $html->assertDontSee('Download APK');
    }

    public function test_renders_apk_button_only_when_apk_set(): void
    {
        $html = $this->blade('<x-public.store-badges :apk="$apk" />', ['apk' => 'https://example.com/app.apk']);

        $html->assertSee('Download APK');
        $html->assertDontSee('App Store');
        $html->assertDontSee('Google Play');
    }

    public function test_renders_nothing_when_all_urls_empty(): void
    {
        $html = $this->blade('<x-public.store-badges />');

        $html->assertDontSee('App Store');
        $html->assertDontSee('Google Play');
        $html->assertDontSee('Download APK');
        $html->assertDontSee('data-store-badges', false);
    }

    public function test_renders_primary_cta_when_cta_url_set(): void
    {
        $html = $this->blade(
            '<x-public.store-badges :ctaUrl="$url" :ctaLabel="$label" />',
            ['url' => 'https://example.com/app', 'label' => 'Grab the app'],
        );

        $html->assertSee('Grab the app');
        $html->assertSee('data-store-badges', false);
    }

    public function test_light_tone_is_emitted_on_the_wrapper(): void
    {
        $html = $this->blade(
            '<x-public.store-badges :ios="$ios" tone="light" />',
            ['ios' => 'https://apps.apple.com/app'],
        );

        $html->assertSee('data-tone="light"', false);
    }
}
