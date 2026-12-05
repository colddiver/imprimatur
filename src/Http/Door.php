<?php
declare(strict_types=1);

namespace App\Http;

use Psr\Http\Message\ServerRequestInterface;

/**
 * Which port a request came in on.
 *
 * nginx sets IMPRIMATUR_DOOR as a FastCGI parameter, `public` on port 8080 and `admin` on port
 * 8081. A client can't set it: an HTTP header would arrive as HTTP_IMPRIMATUR_DOOR, a different
 * name. Without the parameter (the development server), the IMPRIMATUR_DOOR environment variable
 * decides, and without that the request is treated as public, so a mistake fails closed.
 */
enum Door: string
{
    case Public = 'public';
    case Admin = 'admin';

    public const PARAM = 'IMPRIMATUR_DOOR';

    /**
     * @param \Psr\Http\Message\ServerRequestInterface $request The request.
     */
    public static function fromRequest(ServerRequestInterface $request): self
    {
        $value = $request->getServerParams()[self::PARAM] ?? getenv(self::PARAM);

        return is_string($value) ? (self::tryFrom(strtolower($value)) ?? self::Public) : self::Public;
    }

    /**
     * Route prefixes that exist only behind the admin door.
     *
     * @return list<string>
     */
    public static function adminPrefixes(): array
    {
        return ['Admin', 'Api'];
    }

    /**
     * Plugins whose routes exist only behind the admin door.
     *
     * @return list<string>
     */
    public static function adminPlugins(): array
    {
        return ['CakeDC/Users'];
    }

    /**
     * Whether a matched route belongs to the admin door.
     *
     * @param array<string, mixed> $params Routing parameters.
     */
    public static function isAdminRoute(array $params): bool
    {
        return in_array((string)($params['prefix'] ?? ''), self::adminPrefixes(), true)
            || in_array((string)($params['plugin'] ?? ''), self::adminPlugins(), true);
    }
}
