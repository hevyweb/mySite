<?php

namespace App\Tests\Integration\Http;

use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\HttpFoundation\Request;

class TrustedProxiesTest extends KernelTestCase
{
    protected function tearDown(): void
    {
        Request::setTrustedProxies([], Request::HEADER_X_FORWARDED_FOR);
        Request::setTrustedHosts([]);
        parent::tearDown();
    }

    public function testKernelTrustsDefaultProxy(): void
    {
        self::bootKernel();

        $this->assertSame(['127.0.0.1'], Request::getTrustedProxies());
        $this->assertSame([], Request::getTrustedHosts());
    }

    public function testForwardedClientIpIsUsedOnlyFromTrustedProxy(): void
    {
        self::bootKernel();

        $fromProxy = Request::create('/', 'GET', [], [], [], [
            'REMOTE_ADDR' => '127.0.0.1',
            'HTTP_X_FORWARDED_FOR' => '203.0.113.7',
        ]);
        $this->assertSame('203.0.113.7', $fromProxy->getClientIp());

        $spoofed = Request::create('/', 'GET', [], [], [], [
            'REMOTE_ADDR' => '198.51.100.20',
            'HTTP_X_FORWARDED_FOR' => '203.0.113.7',
        ]);
        $this->assertSame('198.51.100.20', $spoofed->getClientIp());
    }
}
