<?php
declare(strict_types=1);

namespace App\Network;

use Psr\Http\Message\ServerRequestInterface;

/**
 * The address of the client that made a request.
 *
 * X-Forwarded-For is believed only when the connection comes from a trusted proxy, and then
 * read from the right: the first address that isn't itself a trusted proxy is the client. The
 * left-hand entries are whatever the client chose to send and are never used.
 */
final class ClientIp
{
    /**
     * @param \Psr\Http\Message\ServerRequestInterface $request The request.
     * @param list<string> $trustedProxies Proxy addresses or CIDR ranges.
     */
    public static function of(ServerRequestInterface $request, array $trustedProxies): string
    {
        $remote = (string)($request->getServerParams()['REMOTE_ADDR'] ?? '');
        if ($remote === '' || !IpRange::inAny($remote, $trustedProxies)) {
            return $remote;
        }

        $chain = array_map('trim', explode(',', $request->getHeaderLine('X-Forwarded-For')));
        foreach (array_reverse($chain) as $hop) {
            if ($hop === '' || filter_var($hop, FILTER_VALIDATE_IP) === false) {
                // A malformed hop means the chain can't be trusted past this point.
                return $remote;
            }
            if (!IpRange::inAny($hop, $trustedProxies)) {
                return $hop;
            }
        }

        return $remote;
    }
}
