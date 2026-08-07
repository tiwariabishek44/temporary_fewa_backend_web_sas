<?php

namespace Tests\Unit\Modules;

use App\Support\Modules\Module;
use PHPUnit\Framework\TestCase;

class ModuleTest extends TestCase
{
    public function test_constructs_from_array_with_all_fields(): void
    {
        $m = Module::fromArray('cms_pages', [
            'name' => 'CMS Pages',
            'description' => 'Static pages.',
            'icon' => 'document-text',
            'color' => 'blue',
            'category' => 'Content',
            'version' => '1.0',
            'default_sectors' => ['*'],
            'default_install' => true,
            'requires' => [],
            'plan_capability' => 'content',
        ]);

        $this->assertSame('cms_pages', $m->key);
        $this->assertSame('CMS Pages', $m->name);
        $this->assertSame('document-text', $m->icon);
        $this->assertTrue($m->defaultInstall);
        $this->assertSame(['*'], $m->defaultSectors);
        $this->assertSame('content', $m->planCapability);
    }

    public function test_applies_sensible_defaults_for_optional_fields(): void
    {
        $m = Module::fromArray('legal_documents', [
            'name' => 'Legal Documents',
        ]);

        $this->assertSame('Legal Documents', $m->name);
        $this->assertNull($m->description);
        $this->assertNull($m->icon);
        $this->assertNull($m->color);
        $this->assertSame('General', $m->category);
        $this->assertSame('1.0', $m->version);
        $this->assertSame([], $m->defaultSectors);
        $this->assertFalse($m->defaultInstall);
        $this->assertSame([], $m->requires);
        $this->assertNull($m->planCapability);
    }

    public function test_belongs_to_sector_handles_wildcard(): void
    {
        $star = Module::fromArray('a', ['name' => 'A', 'default_sectors' => ['*']]);
        $list = Module::fromArray('b', ['name' => 'B', 'default_sectors' => ['cooperative', 'ngo']]);
        $none = Module::fromArray('c', ['name' => 'C', 'default_sectors' => []]);

        $this->assertTrue($star->belongsToSector('cooperative'));
        $this->assertTrue($star->belongsToSector('any-key'));
        $this->assertTrue($list->belongsToSector('cooperative'));
        $this->assertFalse($list->belongsToSector('tourism'));
        $this->assertFalse($none->belongsToSector('generic'));
    }
}
