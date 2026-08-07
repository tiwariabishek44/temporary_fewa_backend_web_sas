<?php

namespace Tests\Unit\Services\Signup;

use App\Services\Signup\SubdomainReservation;
use PHPUnit\Framework\TestCase;

/**
 * Pure-PHP coverage of the format and blocklist legs of the reservation
 * service. The DB-backed legs (committed domains, holds) are exercised via
 * feature tests; this file stays DB-free so it runs anywhere.
 */
class SubdomainReservationFormatTest extends TestCase
{
    private SubdomainReservation $reservation;

    protected function setUp(): void
    {
        parent::setUp();

        // Stub the config helper used by the service.
        if (! function_exists('config')) {
            // shouldn't happen — Laravel testing autoloads it
        }

        $this->seedConfig();
        $this->reservation = new SubdomainReservation();
    }

    private function seedConfig(): void
    {
        $values = [
            'signup.subdomain.min_length' => 3,
            'signup.subdomain.max_length' => 40,
            'signup.subdomain.blocklist' => [
                'www', 'admin', 'api', 'app', 'fewa', 'fewaoms',
            ],
        ];

        // Lightweight config repository for unit context.
        if (! class_exists(\Illuminate\Container\Container::class)) {
            return;
        }

        $container = \Illuminate\Container\Container::getInstance();
        $config = new \Illuminate\Config\Repository($values);
        $container->instance('config', $config);
    }

    public function test_accepts_valid_subdomains(): void
    {
        $this->assertTrue($this->reservation->isFormatValid('acme'));
        $this->assertTrue($this->reservation->isFormatValid('acme-co'));
        $this->assertTrue($this->reservation->isFormatValid('acme123'));
        $this->assertTrue($this->reservation->isFormatValid('a1b'));
    }

    public function test_rejects_invalid_subdomains(): void
    {
        $this->assertFalse($this->reservation->isFormatValid(''));
        $this->assertFalse($this->reservation->isFormatValid('ab'), 'too short');
        $this->assertFalse($this->reservation->isFormatValid('-acme'), 'leading hyphen');
        $this->assertFalse($this->reservation->isFormatValid('acme-'), 'trailing hyphen');
        $this->assertFalse($this->reservation->isFormatValid('Acme'), 'uppercase');
        $this->assertFalse($this->reservation->isFormatValid('ac me'), 'space');
        $this->assertFalse($this->reservation->isFormatValid('ac.me'), 'dot');
    }

    public function test_blocks_reserved_words(): void
    {
        $this->assertTrue($this->reservation->isReservedWord('www'));
        $this->assertTrue($this->reservation->isReservedWord('admin'));
        $this->assertTrue($this->reservation->isReservedWord('fewaoms'));
        $this->assertFalse($this->reservation->isReservedWord('acme'));
    }
}
