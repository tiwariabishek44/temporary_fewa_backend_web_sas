<?php

declare(strict_types=1);

namespace Tests\Unit\Http\Middleware;

use App\Http\Middleware\RedirectToCanonicalDomain;
use Illuminate\Http\Request;
use Tests\TestCase;

class RedirectToCanonicalDomainTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        config([
            'tenancy.central_domains' => ['localhost', '127.0.0.1', 'oms.saas', 'admin.oms.saas'],
            'custom_domain.force_https' => true,
            'custom_domain.www_policy' => 'strip',
            'custom_domain.redirect_to_canonical' => true,
        ]);
    }

    private function request(string $url): Request
    {
        return Request::create($url);
    }

    public function test_central_domain_request_is_never_redirected(): void
    {
        $mw = new RedirectToCanonicalDomain;

        // Even on http and with a canonical host available, central is untouched.
        $target = $mw->resolveTarget($this->request('http://admin.oms.saas/superadmin'), 'club.example.org');

        $this->assertNull($target);
    }

    public function test_subdomain_redirects_to_verified_canonical_custom_domain(): void
    {
        $mw = new RedirectToCanonicalDomain;

        $target = $mw->resolveTarget($this->request('https://acme.oms.saas/news'), 'club.example.org');

        $this->assertSame('https://club.example.org/news', $target);
    }

    public function test_already_on_canonical_https_host_is_not_redirected(): void
    {
        $mw = new RedirectToCanonicalDomain;

        $target = $mw->resolveTarget($this->request('https://club.example.org/news'), 'club.example.org');

        $this->assertNull($target);
    }

    public function test_http_on_canonical_host_upgrades_to_https(): void
    {
        $mw = new RedirectToCanonicalDomain;

        $target = $mw->resolveTarget($this->request('http://club.example.org/news?x=1'), 'club.example.org');

        $this->assertSame('https://club.example.org/news?x=1', $target);
    }

    public function test_www_is_stripped_to_canonical_apex(): void
    {
        $mw = new RedirectToCanonicalDomain;

        $target = $mw->resolveTarget($this->request('https://www.club.example.org/page'), 'club.example.org');

        $this->assertSame('https://club.example.org/page', $target);
    }

    public function test_no_canonical_custom_domain_still_upgrades_https_on_subdomain(): void
    {
        $mw = new RedirectToCanonicalDomain;

        // No verified custom domain (null) -> stay on subdomain but force https.
        $target = $mw->resolveTarget($this->request('http://acme.oms.saas/news'), null);

        $this->assertSame('https://acme.oms.saas/news', $target);
    }

    public function test_no_redirect_when_disabled_and_already_https(): void
    {
        config(['custom_domain.redirect_to_canonical' => false]);
        $mw = new RedirectToCanonicalDomain;

        $target = $mw->resolveTarget($this->request('https://acme.oms.saas/news'), 'club.example.org');

        $this->assertNull($target);
    }

    public function test_force_https_disabled_keeps_http(): void
    {
        config([
            'custom_domain.force_https' => false,
            'custom_domain.redirect_to_canonical' => false,
        ]);
        $mw = new RedirectToCanonicalDomain;

        $target = $mw->resolveTarget($this->request('http://acme.oms.saas/news'), null);

        $this->assertNull($target);
    }
}
