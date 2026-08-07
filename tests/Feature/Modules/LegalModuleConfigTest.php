<?php

namespace Tests\Feature\Modules;

use Tests\TestCase;

class LegalModuleConfigTest extends TestCase
{
    public function test_legal_module_is_universal_and_rebranded(): void
    {
        $module = config('modules.legal_documents');

        $this->assertNotNull($module);
        $this->assertSame('Compliance & Regulation', $module['name']);
        $this->assertSame(['*'], $module['default_sectors']);
        $this->assertSame('Compliance', $module['category']);
        $this->assertFalse($module['default_install']);
    }

    public function test_legal_lang_files_resolve(): void
    {
        $this->assertSame('Compliance & Regulation', __('legal.nav_label', [], 'en'));
        $this->assertIsString(__('legal.nav_label', [], 'ne'));
    }
}
