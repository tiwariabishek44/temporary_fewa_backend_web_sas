<?php

namespace Tests\Feature\Modules;

use Tests\TestCase;

class TrainingModuleRegistryTest extends TestCase
{
    public function test_training_module_is_registered(): void
    {
        $modules = config('modules');
        $this->assertArrayHasKey('training', $modules);

        $training = $modules['training'];
        $this->assertSame('Training', $training['name']);
        $this->assertSame('Documents', $training['category']);
        $this->assertSame(['*'], $training['default_sectors']);
        $this->assertFalse($training['default_install']);
        $this->assertSame('documents', $training['plan_capability']);
        $this->assertContains('certificates', $training['requires']);
    }
}
