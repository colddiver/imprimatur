<?php
declare(strict_types=1);

namespace App\Middleware;

use App\Http\Door;
use Cake\Core\Configure;
use Cake\Http\Exception\BadRequestException;
use Cake\Http\Exception\InternalErrorException;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\MiddlewareInterface;
use Psr\Http\Server\RequestHandlerInterface;

/**
 * Refuses requests whose Host header doesn't name this door's address, which prevents Host
 * header injection (links and redirects built from a forged host).
 *
 * The public door must be addressed as SITE_URL, the admin door as ADMIN_URL. The health check
 * is exempt, because the container calls it on 127.0.0.1. In debug mode an unset address skips
 * the check; in production it is an error.
 */
class HostHeaderMiddleware implements MiddlewareInterface
{
    /**
     * @inheritDoc
     */
    public function process(ServerRequestInterface $request, RequestHandlerInterface $handler): ResponseInterface
    {
        if ($request->getUri()->getPath() === '/healthz') {
            return $handler->handle($request);
        }

        $key = Door::fromRequest($request) === Door::Admin ? 'Imprimatur.adminUrl' : 'Imprimatur.siteUrl';
        $url = (string)Configure::read($key);
        if ($url === '') {
            if (Configure::read('debug')) {
                return $handler->handle($request);
            }
            throw new InternalErrorException(sprintf(
                'SECURITY: %s is not set. Set %s in the environment.',
                $key,
                $key === 'Imprimatur.adminUrl' ? 'ADMIN_URL' : 'SITE_URL',
            ));
        }

        $expected = strtolower((string)parse_url($url, PHP_URL_HOST));
        $actual = strtolower($request->getUri()->getHost());
        if ($expected === '' || $actual !== $expected) {
            throw new BadRequestException('Invalid Host header.');
        }

        return $handler->handle($request);
    }
}
