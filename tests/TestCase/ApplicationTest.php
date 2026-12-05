<?php
declare(strict_types=1);

namespace App\Test\TestCase;

use App\Application;
use App\Middleware\AdminDoorOnlyMiddleware;
use App\Middleware\AdminNetworkMiddleware;
use App\Middleware\ApiAuthMiddleware;
use App\Middleware\DoorMiddleware;
use App\Middleware\HostHeaderMiddleware;
use Cake\Error\Middleware\ErrorHandlerMiddleware;
use Cake\Http\Middleware\BodyParserMiddleware;
use Cake\Http\MiddlewareQueue;
use Cake\Routing\Middleware\RoutingMiddleware;
use Cake\TestSuite\TestCase;

class ApplicationTest extends TestCase
{
    /**
     * The order is part of the security model: the network check and host check run before
     * routing, the door check right after it.
     */
    public function testMiddlewareOrder(): void
    {
        $app = new Application(dirname(__DIR__, 2) . '/config');
        $app->bootstrap();
        $app->pluginBootstrap();
        $queue = $app->middleware(new MiddlewareQueue());

        $expected = [
            ErrorHandlerMiddleware::class,
            AdminNetworkMiddleware::class,
            HostHeaderMiddleware::class,
            RoutingMiddleware::class,
            DoorMiddleware::class,
            ApiAuthMiddleware::class,
            BodyParserMiddleware::class,
            // CSRF, admin door only.
            AdminDoorOnlyMiddleware::class,
            // Login, admin door only.
            AdminDoorOnlyMiddleware::class,
        ];
        $actual = [];
        foreach ($queue as $middleware) {
            $actual[] = $middleware::class;
        }

        $this->assertSame($expected, $actual);
    }
}
