<?php
declare(strict_types=1);

namespace App\Test\TestCase\Network;

use App\Network\IpRange;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class IpRangeTest extends TestCase
{
    /**
     * @return array<string, array{string, string, bool}>
     */
    public static function cases(): array
    {
        return [
            'v4 in /24' => ['192.168.50.20', '192.168.50.0/24', true],
            'v4 outside /24' => ['192.168.2.20', '192.168.50.0/24', false],
            'v4 /12 edge in' => ['172.31.255.255', '172.16.0.0/12', true],
            'v4 /12 edge out' => ['172.32.0.0', '172.16.0.0/12', false],
            'v4 exact' => ['10.0.0.1', '10.0.0.1', true],
            'v4 exact miss' => ['10.0.0.2', '10.0.0.1', false],
            'v4 /0' => ['8.8.8.8', '0.0.0.0/0', true],
            'v6 ula' => ['fd12:3456::1', 'fc00::/7', true],
            'v6 global not ula' => ['2001:db8::1', 'fc00::/7', false],
            'v6 loopback' => ['::1', '::1', true],
            'mapped v4' => ['::ffff:192.168.50.5', '192.168.50.0/24', true],
            'v4 vs v6 range' => ['192.168.50.5', 'fc00::/7', false],
            'garbage ip' => ['not-an-ip', '192.168.50.0/24', false],
            'garbage bits' => ['192.168.50.5', '192.168.50.0/abc', false],
            'too many bits' => ['192.168.50.5', '192.168.50.0/33', false],
            'empty ip' => ['', '0.0.0.0/0', false],
        ];
    }

    #[DataProvider('cases')]
    public function testIn(string $ip, string $range, bool $expected): void
    {
        $this->assertSame($expected, IpRange::in($ip, $range));
    }

    public function testInAny(): void
    {
        $this->assertTrue(IpRange::inAny('10.1.2.3', ['192.168.0.0/16', '10.0.0.0/8']));
        $this->assertFalse(IpRange::inAny('10.1.2.3', []));
    }
}
