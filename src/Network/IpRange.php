<?php
declare(strict_types=1);

namespace App\Network;

/**
 * Matches IPv4 and IPv6 addresses against single addresses and CIDR ranges.
 */
final class IpRange
{
    /**
     * @param string $ip Address to test.
     * @param list<string> $ranges Addresses or CIDR ranges (`192.168.50.0/24`, `fc00::/7`).
     */
    public static function inAny(string $ip, array $ranges): bool
    {
        foreach ($ranges as $range) {
            if (self::in($ip, $range)) {
                return true;
            }
        }

        return false;
    }

    /**
     * @param string $ip Address to test.
     * @param string $range Address or CIDR range.
     */
    public static function in(string $ip, string $range): bool
    {
        [$network, $bits] = array_pad(explode('/', trim($range), 2), 2, null);

        $ip = self::unmapIpv4($ip);
        $network = self::unmapIpv4((string)$network);
        if (!filter_var($ip, FILTER_VALIDATE_IP) || !filter_var($network, FILTER_VALIDATE_IP)) {
            return false;
        }
        $ipBin = (string)inet_pton($ip);
        $netBin = (string)inet_pton($network);
        if (strlen($ipBin) !== strlen($netBin)) {
            return false;
        }

        $maxBits = strlen($ipBin) * 8;
        if ($bits === null) {
            $bits = $maxBits;
        } elseif (!ctype_digit($bits) || (int)$bits > $maxBits) {
            return false;
        }
        $bits = (int)$bits;

        $fullBytes = intdiv($bits, 8);
        if (strncmp($ipBin, $netBin, $fullBytes) !== 0) {
            return false;
        }
        $rest = $bits % 8;
        if ($rest === 0) {
            return true;
        }
        $shift = 8 - $rest;
        $mask = 0xFF << $shift & 0xFF;

        return (ord($ipBin[$fullBytes]) & $mask) === (ord($netBin[$fullBytes]) & $mask);
    }

    /**
     * `::ffff:192.168.50.5` (an IPv4 client on an IPv6 socket) becomes `192.168.50.5`.
     */
    private static function unmapIpv4(string $ip): string
    {
        $ip = trim($ip);

        return stripos($ip, '::ffff:') === 0 && filter_var(substr($ip, 7), FILTER_VALIDATE_IP, FILTER_FLAG_IPV4)
            ? substr($ip, 7)
            : $ip;
    }
}
