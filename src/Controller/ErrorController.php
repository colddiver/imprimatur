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
 * @copyright     Copyright (c) Cake Software Foundation, Inc. (https://cakefoundation.org)
 * @link          https://cakephp.org CakePHP(tm) Project
 * @since         3.3.4
 * @license       https://opensource.org/licenses/mit-license.php MIT License
 */
namespace App\Controller;

use App\Http\Door;
use App\Site\SiteRenderer;
use App\Site\SiteStateFactory;
use App\Theme\ThemeRegistry;
use Cake\Core\Configure;
use Cake\Event\EventInterface;
use Throwable;

/**
 * Error Handling Controller
 *
 * Controller used by ExceptionRenderer to render error responses.
 */
class ErrorController extends AppController
{
    /**
     * Initialization hook method.
     *
     * @return void
     */
    public function initialize(): void
    {
        // Only add parent::initialize() if you are confident your `AppController` is safe.
    }

    /**
     * beforeFilter callback.
     *
     * @param \Cake\Event\EventInterface<\Cake\Controller\Controller> $event Event.
     * @return void
     */
    public function beforeFilter(EventInterface $event): void
    {
    }

    /**
     * beforeRender callback.
     *
     * @param \Cake\Event\EventInterface<\Cake\Controller\Controller> $event Event.
     * @return void
     */
    public function beforeRender(EventInterface $event): void
    {
        parent::beforeRender($event);

        $this->viewBuilder()->setTemplatePath('Error');
        if (!Configure::read('debug') && Door::fromRequest($this->request) === Door::Public) {
            $this->useSiteTheme();
        }
    }

    /**
     * On the public site, an error page is the theme's (its templates/Error/ and layout/error.php,
     * found before the app's by CakePHP's theme lookup), with the site's name, menus and look. If
     * the site can't be loaded (the database is down), the app's plain error page is used instead:
     * an error page must never fail. With debug on, CakePHP's developer page is kept.
     */
    private function useSiteTheme(): void
    {
        try {
            $vars = (new SiteRenderer())->errorVars((new SiteStateFactory())->published());
            $theme = ThemeRegistry::active();
        } catch (Throwable) {
            return;
        }
        $this->viewBuilder()->setTheme($theme->pluginName());
        $this->set($vars);
    }

    /**
     * afterFilter callback.
     *
     * @param \Cake\Event\EventInterface<\Cake\Controller\Controller> $event Event.
     * @return void
     */
    public function afterFilter(EventInterface $event): void
    {
    }
}
