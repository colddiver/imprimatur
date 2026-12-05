<?php
declare(strict_types=1);

/**
 * CakePHP(tm) : Rapid Development Framework (https://cakephp.org)
 * Copyright (c) Cake Software Foundation, Inc. (https://cakefoundation.org)
 *
 * Licensed under The MIT License
 * For full copyright and license information, please see the LICENSE.txt
 * Redistributions of files must retain the above copyright notice.
 *
 * @copyright Copyright (c) Cake Software Foundation, Inc. (https://cakefoundation.org)
 * @link      https://cakephp.org CakePHP(tm) Project
 * @since     3.3.0
 * @license   https://opensource.org/licenses/mit-license.php MIT License
 */
namespace App;

use App\Event\PasswordChangedListener;
use App\Middleware\AdminDoorOnlyMiddleware;
use App\Middleware\AdminNetworkMiddleware;
use App\Middleware\ApiAuthMiddleware;
use App\Middleware\DoorMiddleware;
use App\Middleware\HostHeaderMiddleware;
use App\Service\HealthService;
use Cake\Core\Configure;
use Cake\Core\ContainerInterface;
use Cake\Datasource\FactoryLocator;
use Cake\Error\Middleware\ErrorHandlerMiddleware;
use Cake\Event\EventManagerInterface;
use Cake\Http\BaseApplication;
use Cake\Http\Middleware\BodyParserMiddleware;
use Cake\Http\Middleware\CsrfProtectionMiddleware;
use Cake\Http\MiddlewareQueue;
use Cake\ORM\Locator\TableLocator;
use Cake\Routing\Middleware\RoutingMiddleware;
use CakeDC\Users\Loader\MiddlewareQueueLoader;
use CakeDC\Users\Provider\AuthenticationServiceProvider;
use CakeDC\Users\Provider\AuthorizationServiceProvider;
use Psr\Http\Message\ServerRequestInterface;

/**
 * Application setup class.
 *
 * This defines the bootstrapping logic and middleware layers you
 * want to use in your application.
 */
class Application extends BaseApplication
{
    /**
     * Load all the application configuration and bootstrap logic.
     *
     * @return void
     */
    public function bootstrap(): void
    {
        // Call parent to load bootstrap from files.
        parent::bootstrap();

        // People's accounts, login and TOTP. Its routes are connected explicitly under /admin
        // (config/routes.php) and its middleware runs on the admin door only (below).
        Configure::write('Users.config', ['users']);
        $this->addPlugin('CakeDC/Users', ['routes' => false, 'middleware' => false]);

        // By default, does not allow fallback classes.
        FactoryLocator::add(
            'Table',
            (new TableLocator())->allowFallbackClass(false),
        );
    }

    /**
     * Setup the middleware queue your application will use.
     *
     * @param \Cake\Http\MiddlewareQueue $middlewareQueue The middleware queue to setup.
     * @return \Cake\Http\MiddlewareQueue The updated middleware queue.
     */
    public function middleware(MiddlewareQueue $middlewareQueue): MiddlewareQueue
    {
        $middlewareQueue
            // Catch any exceptions in the lower layers, and make an error page/response.
            ->add(new ErrorHandlerMiddleware(Configure::read('Error'), $this))

            // The admin door answers only to the LAN and WireGuard (and loopback).
            ->add(new AdminNetworkMiddleware())

            // The Host header must name this door's address (SITE_URL or ADMIN_URL).
            ->add(new HostHeaderMiddleware())

            ->add(new RoutingMiddleware($this))

            // Admin and API routes don't exist on the public door. After routing, so it
            // decides on the matched route, not on the spelling of the URL.
            ->add(new DoorMiddleware())

            // The agent API authenticates with bot tokens, not sessions.
            ->add(new ApiAuthMiddleware())

            ->add(new BodyParserMiddleware())

            // CSRF tokens for the admin's forms, admin door only: the public door sets no
            // cookie at all. The agent API uses bot tokens instead. The contact form (on the
            // public site, which the admin door shows too) is on cached pages that can't carry
            // a token: its signed, single-use spam-check challenge and a same-origin check take
            // that role (ContactController). Payment buttons are on cached pages too; they only
            // send a visitor to Stripe, and Stripe's webhook is signed (PaymentsController).
            ->add(new AdminDoorOnlyMiddleware((new MiddlewareQueue())->add((new CsrfProtectionMiddleware([
                'httponly' => true,
                'secure' => !Configure::read('debug'),
                'samesite' => 'Strict',
            ]))->skipCheckCallback(
                fn(ServerRequestInterface $request): bool => ($request->getAttribute('params')['prefix'] ?? null) === null
                    && ($request->getAttribute('params')['plugin'] ?? null) === null
                    && in_array($request->getAttribute('params')['controller'] ?? null, ['Contact', 'Payments'], true),
            ))))

            // Login, TOTP and role checks (CakeDC/Users), admin door only.
            ->add(new AdminDoorOnlyMiddleware($this->loginMiddleware()));

        return $middlewareQueue;
    }

    /**
     * Register application container services.
     *
     * @param \Cake\Core\ContainerInterface $container The Container to update.
     * @return void
     * @link https://book.cakephp.org/5/en/development/dependency-injection.html#dependency-injection
     */

    /**
     * The CakeDC/Users middleware stack, built by the plugin's own loader.
     */
    private function loginMiddleware(): MiddlewareQueue
    {
        $loader = new MiddlewareQueueLoader();

        return $loader(new MiddlewareQueue(), new AuthenticationServiceProvider(), new AuthorizationServiceProvider());
    }

    public function services(ContainerInterface $container): void
    {
        $container->add(HealthService::class);
    }

    /**
     * Register custom event listeners here
     *
     * @param \Cake\Event\EventManagerInterface $eventManager
     * @return \Cake\Event\EventManagerInterface
     * @link https://book.cakephp.org/5/en/core-libraries/events.html#registering-listeners
     */
    public function events(EventManagerInterface $eventManager): EventManagerInterface
    {
        $eventManager->on(new PasswordChangedListener());

        return $eventManager;
    }
}
