<?php

namespace Tests\Feature\Web;

use Tests\TestCase;

class LocaleSelectionTest extends TestCase
{
    public function test_locale_selection_sets_cookie(): void
    {
        $response = $this->post('/locale', ['locale' => 'ne']);

        $response->assertRedirect();
        $response->assertCookie('fewaoms_locale', 'ne');
    }

    public function test_invalid_locale_returns_validation_error(): void
    {
        $this->post('/locale', ['locale' => 'fr'])
            ->assertSessionHasErrors('locale');
    }
}
