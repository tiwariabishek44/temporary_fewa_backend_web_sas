<?php

namespace Tests\Unit\Services\IdCards;

use App\Services\IdCards\Renderer;
use PHPUnit\Framework\TestCase;
use ReflectionClass;

/**
 * Unit coverage for the Renderer's generic token machinery, exercised in
 * isolation (no driver, filesystem, container or DB): the dynamic map that
 * turns any scalar payload key into a {{key}} replacement, and the sweep that
 * guarantees a declared-but-unprovided token renders blank.
 */
class RendererDynamicTokenTest extends TestCase
{
    private Renderer $renderer;

    protected function setUp(): void
    {
        parent::setUp();

        // The two methods under test touch none of the constructor deps, so we
        // build the instance without invoking the constructor.
        $this->renderer = (new ReflectionClass(Renderer::class))->newInstanceWithoutConstructor();
    }

    /**
     * @param  array<int, mixed>  $args
     */
    private function call(string $method, array $args): mixed
    {
        $ref = new \ReflectionMethod(Renderer::class, $method);
        $ref->setAccessible(true);

        return $ref->invokeArgs($this->renderer, $args);
    }

    public function test_dynamic_map_turns_scalar_payload_keys_into_tokens(): void
    {
        $map = $this->call('dynamicTokenMap', [[
            'position' => 'Secretary',
            'citizenship_no' => '12-34-56',
            'joined_bs' => '२०८१ बैशाख १',
        ]]);

        $this->assertSame('Secretary', $map['{{position}}']);
        $this->assertSame('12-34-56', $map['{{citizenship_no}}']);
        $this->assertSame('२०८१ बैशाख १', $map['{{joined_bs}}']);
    }

    public function test_dynamic_map_xml_escapes_values(): void
    {
        $map = $this->call('dynamicTokenMap', [['position' => 'R&D <lead>']]);

        $this->assertSame('R&amp;D &lt;lead&gt;', $map['{{position}}']);
    }

    public function test_dynamic_map_skips_non_scalar_values(): void
    {
        $map = $this->call('dynamicTokenMap', [[
            'position' => 'Member',
            'custom_field_values' => ['a' => 'b'],
        ]]);

        $this->assertArrayHasKey('{{position}}', $map);
        $this->assertArrayNotHasKey('{{custom_field_values}}', $map);
    }

    public function test_strip_unresolved_tokens_blanks_leftover_tokens(): void
    {
        $svg = '<text>{{position}}</text><text>Name</text>';

        $this->assertSame('<text></text><text>Name</text>', $this->call('stripUnresolvedTokens', [$svg]));
    }

    public function test_strip_leaves_resolved_markup_intact(): void
    {
        // No {{...}} tokens remain → string is returned unchanged (no-op for
        // fully-mapped existing layouts).
        $svg = '<rect fill="#12284C"/><text>Secretary</text>';

        $this->assertSame($svg, $this->call('stripUnresolvedTokens', [$svg]));
    }
}
