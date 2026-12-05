<?php
declare(strict_types=1);

namespace App\Middleware;

use App\Http\Door;
use Cake\Http\Exception\NotFoundException;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\MiddlewareInterface;
use Psr\Http\Server\RequestHandlerInterface;

/**
 * Makes the admin and agent API routes not exist on the public door.
 *
 * Runs after routing, on the matched route's prefix rather than on the path, so no spelling of
 * a URL can reach an admin controller through the public port. nginx also refuses /admin and
 * /api on that port before PHP is involved.
 */
class DoorMiddleware implements MiddlewareInterface
{
    /**
     * @inheritDoc
     */
    public function process(ServerRequestInterface $request, RequestHandlerInterface $handler): ResponseInterface
    {
        $door = Door::fromRequest($request);
        $params = (array)$request->getAttribute('params', []);

        if ($door === Door::Public && Door::isAdminRoute($params)) {
            throw new NotFoundException();
        }

        return $handler->handle($request->withAttribute('door', $door));
    }
}
