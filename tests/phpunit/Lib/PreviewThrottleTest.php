<?php

namespace Lle\PdfGeneratorBundle\Tests\Lib;

use Lle\PdfGeneratorBundle\Lib\PreviewThrottle;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Cache\Adapter\ArrayAdapter;

class PreviewThrottleTest extends TestCase
{
    public function testLimitPerUserAndWindow(): void
    {
        $throttle = new PreviewThrottle(new ArrayAdapter(), 2, 60);
        $now = 1_000_020;

        $this->assertSame(0, $throttle->hit('alice', $now));
        $this->assertSame(0, $throttle->hit('alice', $now + 1));
        $wait = $throttle->hit('alice', $now + 10);
        $this->assertGreaterThan(0, $wait);
        $this->assertLessThanOrEqual(60, $wait);

        // another user has his own count
        $this->assertSame(0, $throttle->hit('bob', $now + 10));
        // next window
        $this->assertSame(0, $throttle->hit('alice', $now + 60));
    }

    public function testZeroMeansNoLimit(): void
    {
        $throttle = new PreviewThrottle(new ArrayAdapter(), 0);

        for ($i = 0; $i < 50; $i++) {
            $this->assertSame(0, $throttle->hit('alice', 1000));
        }
    }
}
