<?php

namespace Tests\Feature\Api;

use Tests\TestCase;

class TestEndpointEnvelopeTest extends TestCase
{
    public function test_test_endpoint_returns_standard_envelope(): void
    {
        $this->getJson('/api/v1/test')
            ->assertOk()
            ->assertJson([
                'data' => [
                    'status' => 'success',
                    'message' => 'basic',
                ],
                'error' => null,
            ])
            ->assertJsonStructure([
                'data' => ['status', 'message'],
                'meta',
                'error',
            ]);
    }
}
