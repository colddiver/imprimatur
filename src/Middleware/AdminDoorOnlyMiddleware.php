<?php
declare(strict_types=1);

namespace App\Middleware;

use App\Http\Door;
use Cake\Http\MiddlewareQueue;
use Cake\Http\Runner;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\MiddlewareInterface;
use Psr\Http\Server\RequestHandlerInterface;

/**
 * Runs a queue of middleware on the admin door only.
 *
 * Wraps the login stack (CakeDC/Users: authentication, TOTP, authorization) and the CSRF check.
 * On the public door they don't run at all: no session is read or started, no cookie is set,
 * and no login code is reachable from the internet.
 */
class AdminDoorOnlyMiddleware implements MiddlewareInterface
{
    public function __construct(private readonly MiddlewareQueue $queue)
    {
    }

    public function process(ServerRequestInterface $request, RequestHandlerInterface $handler): ResponseInterface
    {
        // Not on the public door, and not for the agent API (bots use tokens, see ApiAuthMiddleware).
        $params = (array)$request->getAttribute('params', []);
        if (Door::fromRequest($request) !== Door::Admin || ($params['prefix'] ?? null) === 'Api') {
            return $handler->handle($request);
        }
        $this->queue->rewind();

        return (new Runner())->run($this->queue, $request, $handler);
    }
}
