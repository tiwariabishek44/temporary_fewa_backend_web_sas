<?php

namespace Tests\Unit\Services\AdBanners;

use App\Services\AdBanners\AdBannerUrlNormalizer;
use PHPUnit\Framework\TestCase;

class AdBannerUrlNormalizerTest extends TestCase
{
    private AdBannerUrlNormalizer $normalizer;

    protected function setUp(): void
    {
        parent::setUp();
        $this->normalizer = new AdBannerUrlNormalizer();
    }

    public function test_it_prepends_https_when_scheme_missing(): void
    {
        $result = $this->normalizer->normalize('example.com');

        $this->assertTrue($result['ok']);
        $this->assertSame('https://example.com', $result['url']);
    }

    public function test_it_keeps_existing_https(): void
    {
        $result = $this->normalizer->normalize('https://foo.np/page?x=1');

        $this->assertTrue($result['ok']);
        $this->assertSame('https://foo.np/page?x=1', $result['url']);
    }

    public function test_it_forces_https_when_http_provided(): void
    {
        $result = $this->normalizer->normalize('http://example.com');

        $this->assertTrue($result['ok']);
        $this->assertSame('https://example.com', $result['url']);
    }

    public function test_it_lowercases_host(): void
    {
        $result = $this->normalizer->normalize('https://Example.Com/Path');

        $this->assertTrue($result['ok']);
        $this->assertSame('https://example.com/Path', $result['url']);
    }

    public function test_it_accepts_two_label_tld(): void
    {
        $result = $this->normalizer->normalize('foo.org.np');

        $this->assertTrue($result['ok']);
        $this->assertSame('https://foo.org.np', $result['url']);
    }

    public function test_it_rejects_unknown_tld(): void
    {
        $result = $this->normalizer->normalize('example.xyz');

        $this->assertFalse($result['ok']);
        $this->assertStringContainsString('TLD', $result['error']);
    }

    public function test_it_rejects_empty_input(): void
    {
        $result = $this->normalizer->normalize('   ');

        $this->assertFalse($result['ok']);
    }

    public function test_it_rejects_garbage(): void
    {
        $result = $this->normalizer->normalize('not a url');

        $this->assertFalse($result['ok']);
    }

    public function test_it_preserves_path_query_and_fragment(): void
    {
        $result = $this->normalizer->normalize('foo.com/a/b?x=1&y=2#frag');

        $this->assertTrue($result['ok']);
        $this->assertSame('https://foo.com/a/b?x=1&y=2#frag', $result['url']);
    }
}
