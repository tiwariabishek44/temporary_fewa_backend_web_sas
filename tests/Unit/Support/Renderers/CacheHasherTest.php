<?php

namespace Tests\Unit\Support\Renderers;

use App\Support\Renderers\CacheHasher;
use Tests\TestCase;

class CacheHasherTest extends TestCase
{
    public function test_same_inputs_produce_same_hash(): void
    {
        $a = CacheHasher::hash(templateId: 1, templateUpdatedAt: '2026-05-14 10:00:00', payload: ['name' => 'Alice']);
        $b = CacheHasher::hash(templateId: 1, templateUpdatedAt: '2026-05-14 10:00:00', payload: ['name' => 'Alice']);
        $this->assertSame($a, $b);
    }

    public function test_different_payload_produces_different_hash(): void
    {
        $a = CacheHasher::hash(templateId: 1, templateUpdatedAt: '2026-05-14 10:00:00', payload: ['name' => 'Alice']);
        $b = CacheHasher::hash(templateId: 1, templateUpdatedAt: '2026-05-14 10:00:00', payload: ['name' => 'Bob']);
        $this->assertNotSame($a, $b);
    }

    public function test_hash_is_stable_against_payload_key_order(): void
    {
        $a = CacheHasher::hash(templateId: 1, templateUpdatedAt: '2026-05-14 10:00:00', payload: ['name' => 'A', 'phone' => '123']);
        $b = CacheHasher::hash(templateId: 1, templateUpdatedAt: '2026-05-14 10:00:00', payload: ['phone' => '123', 'name' => 'A']);
        $this->assertSame($a, $b);
    }
}
