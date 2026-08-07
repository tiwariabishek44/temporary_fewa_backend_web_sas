<?php

namespace Tests\Unit\Support\Tenancy;

use App\Support\Tenancy\TenantPaths;
use PHPUnit\Framework\TestCase;

class TenantPathsTest extends TestCase
{
    public function test_branding_paths(): void
    {
        $this->assertSame('branding/logo.png', TenantPaths::brandingLogo());
        $this->assertSame('branding/favicon.ico', TenantPaths::brandingFavicon());
        $this->assertSame('branding/pwa-192.png', TenantPaths::brandingPwa192());
        $this->assertSame('branding/pwa-512.png', TenantPaths::brandingPwa512());
    }

    public function test_member_photo(): void
    {
        $this->assertSame('members/123/photo.jpg', TenantPaths::memberPhoto(123));
    }

    public function test_news_cover(): void
    {
        $this->assertSame('news/9/cover.jpg', TenantPaths::newsCover(9));
    }

    public function test_certificate(): void
    {
        $this->assertSame('certificates/c-77.pdf', TenantPaths::certificate('c-77'));
    }

    public function test_document(): void
    {
        $this->assertSame('documents/Member/42/scan.pdf', TenantPaths::document('Member', 42, 'scan.pdf'));
    }

    public function test_import_and_export(): void
    {
        $this->assertSame('imports/batch-7.csv', TenantPaths::import('batch-7.csv'));
        $this->assertSame('exports/2026-05/dump.zip', TenantPaths::export('2026-05/dump.zip'));
    }
}
