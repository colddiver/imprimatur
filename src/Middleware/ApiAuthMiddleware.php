<?php
declare(strict_types=1);

namespace App\Middleware;

use App\Network\ClientIp;
use App\Service\BotService;
use Cake\Cache\Cache;
use Cake\Core\Configure;
use Cake\Http\Response;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\MiddlewareInterface;
use Psr\Http\Server\RequestHandlerInterface;

/**
 * Authenticates the agent API (routes under the Api prefix) with bot tokens:
 * `Authorization: Bearer imp_…`. Sets the `bot` request attribute, or answers 401.
 *
 * Also limits each bot to a number of requests per ten minutes, so a runaway agent can't
 * flood the server.
 */
class ApiAuthMiddleware implements MiddlewareInterface
{
    public const RATE_LIMIT = 600;

    public function process(ServerRequestInterface $request, RequestHandlerInterface $handler): ResponseInterface
    {
        $params = (array)$request->getAttribute('params', []);
        if (($params['prefix'] ?? null) !== 'Api') {
            return $handler->handle($request);
        }

        $header = $request->getHeaderLine('Authorization');
        $token = str_starts_with($header, 'Bearer ') ? trim(substr($header, 7)) : '';
        /** @var list<string> $proxies */
        $proxies = (array)Configure::read('Imprimatur.trustedProxies', []);
        $bot = $token === '' ? null : (new BotService())->authenticate($token, ClientIp::of($request, $proxies));
        if ($bot === null) {
            return $this->json(401, ['error' => 'A valid bot token is required: Authorization: Bearer imp_…']);
        }

        $window = intdiv(time(), 600);
        $key = sprintf('api_rate_%d_%d', $bot->get('id'), $window);
        $count = (int)Cache::read($key, '_imprimatur_rate_') + 1;
        Cache::write($key, $count, '_imprimatur_rate_');
        if ($count > self::RATE_LIMIT) {
            return $this->json(429, ['error' => 'Too many requests. Try again in a few minutes.']);
        }

        return $handler->handle($request->withAttribute('bot', $bot));
    }

    /**
     * @param array<string, mixed> $body
     */
    private function json(int $status, array $body): ResponseInterface
    {
        return (new Response())
            ->withStatus($status)
            ->withType('application/json')
            ->withStringBody((string)json_encode($body));
    }
}
