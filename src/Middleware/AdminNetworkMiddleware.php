<?php
declare(strict_types=1);

namespace App\Middleware;

use App\Http\Door;
use App\Network\ClientIp;
use App\Network\IpRange;
use Cake\Core\Configure;
use Cake\Http\Exception\ForbiddenException;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\MiddlewareInterface;
use Psr\Http\Server\RequestHandlerInterface;

/**
 * Answers on the admin door only to clients on the allowed networks (the LAN and WireGuard).
 *
 * Nginx Proxy Manager's access list does the same job in front of the container; this is the
 * second lock, so a proxy mistake doesn't expose the admin. Loopback is always allowed, for the
 * container's own health check.
 */
class AdminNetworkMiddleware implements MiddlewareInterface
{
    private const LOOPBACK = ['127.0.0.0/8', '::1'];

    /**
     * @inheritDoc
     */
    public function process(ServerRequestInterface $request, RequestHandlerInterface $handler): ResponseInterface
    {
        if (Door::fromRequest($request) !== Door::Admin) {
            return $handler->handle($request);
        }

        /** @var list<string> $proxies */
        $proxies = (array)Configure::read('Imprimatur.trustedProxies', []);
        /** @var list<string> $allowed */
        $allowed = (array)Configure::read('Imprimatur.adminAllowedNetworks', []);

        $client = ClientIp::of($request, $proxies);
        if (!IpRange::inAny($client, [...self::LOOPBACK, ...$allowed])) {
            throw new ForbiddenException();
        }

        return $handler->handle($request->withAttribute('clientIp', $client));
    }
}
