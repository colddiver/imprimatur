<?php
/**
 * Routes. Every route is explicit: there are no fallback routes, so no URL reaches a controller
 * action that wasn't deliberately connected here.
 *
 * Routes under the Admin and Api prefixes, and the CakeDC/Users routes, exist only on the admin
 * door (port 8081). The DoorMiddleware answers 404 for them on the public door, and nginx
 * refuses /admin, /api, /users, /login and /logout on that port before PHP sees the request.
 *
 * The public site's catch-all comes last: any other path is a page, a redirect or a 404.
 */

use Cake\Core\Configure;
use Cake\Routing\Route\DashedRoute;
use Cake\Routing\RouteBuilder;

return function (RouteBuilder $routes): void {
    $routes->setRouteClass(DashedRoute::class);

    // People: login, TOTP and account management (CakeDC/Users), under /admin.
    $routes->scope('/admin', ['plugin' => 'CakeDC/Users', 'controller' => 'Users'], function (RouteBuilder $builder): void {
        $builder->connect('/login', ['action' => 'login']);
        $builder->connect('/logout', ['action' => 'logout']);
        $builder->connect('/verify', ['action' => 'verify']);
        $builder->connect('/profile', ['action' => 'profile']);
        $builder->connect('/password', ['action' => 'changePassword']);

        // Password reset by email, only when outgoing mail is configured (SMTP_URL). The link
        // signs nobody in: after the new password, the authenticator code is still needed.
        if (Configure::read('Imprimatur.mail.enabled')) {
            $builder->connect('/password/forgot', ['action' => 'requestResetPassword']);
            $builder->connect('/password/reset/{token}', ['action' => 'resetPassword'], ['pass' => ['token'], 'token' => '[0-9a-f]{32}']);
        }
    });

    // Admin (admin door only).
    $routes->prefix('Admin', ['path' => '/admin'], function (RouteBuilder $builder): void {
        $builder->connect('/', ['controller' => 'Dashboard', 'action' => 'index']);
        $builder->connect('/setup/{token}', ['controller' => 'Setup', 'action' => 'index'], ['pass' => ['token'], 'token' => '[0-9a-f]{64}']);

        $builder->connect('/changesets', ['controller' => 'Changesets', 'action' => 'index']);
        $builder->connect('/changesets/add', ['controller' => 'Changesets', 'action' => 'add']);
        $builder->connect('/changesets/{id}', ['controller' => 'Changesets', 'action' => 'view'], ['pass' => ['id'], 'id' => '\d+']);
        $builder->connect('/changesets/{id}/{action}', ['controller' => 'Changesets'], [
            'pass' => ['id'],
            'id' => '\d+',
            'action' => 'select|submit|abandon|publish|remove-item|resolve',
        ]);
        $builder->connect('/publishes/{id}/revert', ['controller' => 'Changesets', 'action' => 'revert'], ['pass' => ['id'], 'id' => '\d+']);

        $builder->connect('/pages', ['controller' => 'Pages', 'action' => 'index']);
        $builder->connect('/pages/add', ['controller' => 'Pages', 'action' => 'edit']);
        $builder->connect('/pages/arrange', ['controller' => 'Pages', 'action' => 'arrange']);
        $builder->connect('/pages/{id}', ['controller' => 'Pages', 'action' => 'edit'], ['pass' => ['id'], 'id' => '\d+']);
        $builder->connect('/pages/{id}/{action}', ['controller' => 'Pages'], [
            'pass' => ['id'],
            'id' => '\d+',
            'action' => 'move|delete',
        ]);

        $builder->connect('/menus/{name}', ['controller' => 'Menus', 'action' => 'edit'], ['pass' => ['name'], 'name' => '[a-z][a-z0-9-]*']);

        $builder->connect('/library', ['controller' => 'Library', 'action' => 'index']);
        $builder->connect('/library/upload', ['controller' => 'Library', 'action' => 'upload']);
        $builder->connect('/library/delete', ['controller' => 'Library', 'action' => 'delete']);
        $builder->connect('/library/{name}', ['controller' => 'Library', 'action' => 'edit'], ['pass' => ['name'], 'name' => '[a-z0-9-]+']);
        $builder->connect(
            '/library/{name}/versions/{version}/delete',
            ['controller' => 'Library', 'action' => 'purge'],
            ['pass' => ['name', 'version'], 'name' => '[a-z0-9-]+', 'version' => '\d+'],
        );

        $builder->connect('/messages', ['controller' => 'Messages', 'action' => 'index']);
        $builder->connect('/messages/{id}', ['controller' => 'Messages', 'action' => 'view'], ['pass' => ['id'], 'id' => '\d+']);
        $builder->connect('/messages/{id}/{action}', ['controller' => 'Messages'], ['pass' => ['id'], 'id' => '\d+', 'action' => 'handle|delete']);

        $builder->connect('/settings', ['controller' => 'Settings', 'action' => 'index']);
        $builder->connect('/settings/{action}', ['controller' => 'Settings'], ['action' => 'test-email|test-telegram']);
        $builder->connect('/system', ['controller' => 'System', 'action' => 'index']);

        $builder->connect('/payments', ['controller' => 'Payments', 'action' => 'index']);
        $builder->connect('/payments/{action}', ['controller' => 'Payments'], ['action' => 'add|refresh|replace|remove']);

        $builder->connect('/people', ['controller' => 'People', 'action' => 'index']);
        $builder->connect('/people/add', ['controller' => 'People', 'action' => 'add']);
        $builder->connect('/people/{id}/update', ['controller' => 'People', 'action' => 'update'], ['pass' => ['id'], 'id' => '[0-9a-f-]{36}']);

        $builder->connect('/bots', ['controller' => 'Bots', 'action' => 'index']);
        $builder->connect('/bots/add', ['controller' => 'Bots', 'action' => 'add']);
        $builder->connect('/bots/{id}/{action}', ['controller' => 'Bots'], ['pass' => ['id'], 'id' => '\d+', 'action' => 'rotate|revoke']);
        $builder->connect('/audit', ['controller' => 'Audit', 'action' => 'index']);
        $builder->connect('/import', ['controller' => 'Import', 'action' => 'index']);

        $builder->connect('/preview/{id}/*', ['controller' => 'Preview', 'action' => 'show'], ['pass' => ['id'], 'id' => '\d+']);
        $builder->connect('/theme-preview/{theme}/*', ['controller' => 'Preview', 'action' => 'theme'], ['pass' => ['theme'], 'theme' => '[a-z0-9_-]+']);
        $builder->connect('/media/{id}', ['controller' => 'Media', 'action' => 'file'], ['pass' => ['id'], 'id' => '\d+']);
    });

    // Agent API (admin door only, bot tokens). JSON.
    $routes->prefix('Api', ['path' => '/api'], function (RouteBuilder $builder): void {
        $builder->setExtensions([]);
        $id = ['id' => '\d+'];
        $builder->connect('/site', ['controller' => 'Site', 'action' => 'index'])->setMethods(['GET']);
        $builder->connect('/nodes/{id}', ['controller' => 'Site', 'action' => 'node'], ['pass' => ['id']] + $id)->setMethods(['GET']);

        $builder->connect('/changesets', ['controller' => 'Changesets', 'action' => 'index'])->setMethods(['GET']);
        $builder->connect('/changesets', ['controller' => 'Changesets', 'action' => 'add'])->setMethods(['POST']);
        $builder->connect('/changesets/{id}', ['controller' => 'Changesets', 'action' => 'view'], ['pass' => ['id']] + $id)->setMethods(['GET']);
        $builder->connect('/changesets/{id}/nodes', ['controller' => 'Changesets', 'action' => 'addPage'], ['pass' => ['id']] + $id)->setMethods(['POST']);
        $builder->connect('/changesets/{id}/nodes/{node}', ['controller' => 'Changesets', 'action' => 'node'], ['pass' => ['id', 'node'], 'node' => '\d+'] + $id)->setMethods(['GET']);
        $builder->connect('/changesets/{id}/nodes/{node}', ['controller' => 'Changesets', 'action' => 'savePage'], ['pass' => ['id', 'node'], 'node' => '\d+'] + $id)->setMethods(['PUT', 'PATCH']);
        $builder->connect('/changesets/{id}/moves', ['controller' => 'Changesets', 'action' => 'move'], ['pass' => ['id']] + $id)->setMethods(['POST']);
        $builder->connect('/changesets/{id}/deletes', ['controller' => 'Changesets', 'action' => 'delete'], ['pass' => ['id']] + $id)->setMethods(['POST']);
        $builder->connect('/changesets/{id}/menus/{name}', ['controller' => 'Changesets', 'action' => 'menu'], ['pass' => ['id', 'name'], 'name' => '[a-z][a-z0-9-]*'] + $id)->setMethods(['PUT']);
        $builder->connect('/changesets/{id}/media', ['controller' => 'Changesets', 'action' => 'upload'], ['pass' => ['id']] + $id)->setMethods(['POST']);
        $builder->connect('/changesets/{id}/media/{name}', ['controller' => 'Changesets', 'action' => 'mediaMeta'], ['pass' => ['id', 'name'], 'name' => '[a-z0-9-]+'] + $id)->setMethods(['PATCH']);
        $builder->connect('/changesets/{id}/redirects', ['controller' => 'Changesets', 'action' => 'addRedirect'], ['pass' => ['id']] + $id)->setMethods(['POST']);
        $builder->connect('/changesets/{id}/items/{item}', ['controller' => 'Changesets', 'action' => 'removeItem'], ['pass' => ['id', 'item'], 'item' => '\d+'] + $id)->setMethods(['DELETE']);
        $builder->connect('/changesets/{id}/submit', ['controller' => 'Changesets', 'action' => 'submit'], ['pass' => ['id']] + $id)->setMethods(['POST']);

        $builder->connect('/changesets/{id}/media/{name}/file', ['controller' => 'Changesets', 'action' => 'mediaFile'], ['pass' => ['id', 'name'], 'name' => '[a-z0-9-]+'] + $id)->setMethods(['GET']);
        $builder->connect('/imports/wordpress', ['controller' => 'Changesets', 'action' => 'importWordpress'])->setMethods(['POST']);

        // Anything else under /api, including any attempt to publish: a JSON 404.
        $builder->connect('/*', ['controller' => 'Site', 'action' => 'notFound']);
    });

    // Public site (both doors).
    $routes->scope('/', function (RouteBuilder $builder): void {
        $builder->connect('/healthz', ['controller' => 'Health', 'action' => 'index']);
        $builder->connect(
            '/{file}',
            ['controller' => 'SiteIcon', 'action' => 'show'],
            ['pass' => ['file'], 'file' => 'favicon\\.ico|icon-192\\.png|icon-512\\.png|apple-touch-icon\\.png'],
        );
        $builder->connect(
            '/m/{sha}/{file}',
            ['controller' => 'Media', 'action' => 'show'],
            ['pass' => ['sha', 'file'], 'sha' => '[0-9a-f]{64}', 'file' => '[a-z0-9-]+\.[a-z0-9]{2,4}'],
        );

        // Map images made at publish (StaticMap); nginx serves them directly in the container.
        $builder->connect(
            '/_map/{file}',
            ['controller' => 'Media', 'action' => 'map'],
            ['pass' => ['file'], 'file' => '[0-9a-f]{64}\.webp'],
        );

        // The contact form (ContactController). Page slugs can't contain "_", so no page can
        // take these paths.
        $builder->connect('/_contact/challenge', ['controller' => 'Contact', 'action' => 'challenge'])->setMethods(['GET']);
        $builder->connect('/_contact', ['controller' => 'Contact', 'action' => 'send'])->setMethods(['POST']);
        $builder->connect('/_contact/sent/{id}', ['controller' => 'Contact', 'action' => 'sent'], ['pass' => ['id'], 'id' => '\d{1,10}'])->setMethods(['GET']);

        // Payments through Stripe (PaymentsController).
        $builder->connect('/_pay', ['controller' => 'Payments', 'action' => 'pay'])->setMethods(['POST']);
        $builder->connect(
            '/_pay/thanks/{id}/{key}',
            ['controller' => 'Payments', 'action' => 'thanks'],
            ['pass' => ['id', 'key'], 'id' => '\d{1,10}', 'key' => '[a-z0-9]+(?:-[a-z0-9]+)*'],
        )->setMethods(['GET']);
        $builder->connect('/_stripe/webhook', ['controller' => 'Payments', 'action' => 'webhook'])->setMethods(['POST']);

        $builder->connect('/', ['controller' => 'Site', 'action' => 'show']);
        $builder->connect('/*', ['controller' => 'Site', 'action' => 'show']);
    });
};
