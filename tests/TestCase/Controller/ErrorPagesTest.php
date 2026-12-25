<?php
declare(strict_types=1);

namespace App\Test\TestCase\Controller;

use App\Controller\ErrorController;
use App\Error\AppExceptionRenderer;
use App\Service\SettingsService;
use App\Test\TestCase\ContentTestCase;
use Cake\Core\Configure;
use Cake\Http\Exception\NotFoundException;
use Cake\Http\Response;
use Cake\Http\ServerRequest;
use Cake\I18n\I18n;
use Cake\TestSuite\IntegrationTestTrait;

/**
 * Error pages on the public site look like the site: the theme's templates/Error/ and
 * layout/error.php, with its header, footer and colors. They were the app's plain placeholder.
 */
class ErrorPagesTest extends ContentTestCase
{
    use IntegrationTestTrait;

    private mixed $debug;

    protected function setUp(): void
    {
        parent::setUp();
        $this->debug = Configure::read('debug');
        Configure::write('debug', false);
        Configure::write('Imprimatur.siteUrl', 'https://www.example.test');
        Configure::write('Imprimatur.adminUrl', 'https://admin.example.test');
        Configure::write('Imprimatur.adminAllowedNetworks', ['192.168.50.0/24']);
        $this->publishBasicSite();
    }

    protected function tearDown(): void
    {
        Configure::write('debug', $this->debug);
        parent::tearDown();
    }

    private function door(string $door): void
    {
        $this->_request = [];
        $this->configRequest(['environment' => [
            'IMPRIMATUR_DOOR' => $door,
            'REMOTE_ADDR' => '192.168.50.20',
            'HTTP_HOST' => $door === 'admin' ? 'admin.example.test' : 'www.example.test',
        ]]);
    }

    private function missingMedia(): string
    {
        return '/m/' . str_repeat('a', 64) . '/missing.png';
    }

    public function testClientErrorUsesTheTheme(): void
    {
        $this->door('public');
        $this->get($this->missingMedia());
        $this->assertResponseCode(404);
        $this->assertResponseContains('class="site-header"');
        $this->assertResponseContains('css/theme.css?v=');
        $this->assertResponseContains('<p class="error-code text-body-secondary mb-2">404</p>');
        $this->assertResponseContains('<h1 class="page-title">Page not found</h1>');
        $this->assertResponseContains('<meta name="robots" content="noindex, nofollow">');
        $this->assertResponseNotContains('placeholder');
    }

    public function testServerErrorUsesTheTheme(): void
    {
        // Without the site's address the app refuses every public request (a 500).
        Configure::write('Imprimatur.siteUrl', '');
        $this->door('public');
        $this->get('/');
        $this->assertResponseCode(500);
        $this->assertResponseContains('class="site-header"');
        $this->assertResponseContains('Something went wrong on our side');
        $this->assertResponseNotContains('siteUrl', 'never the exception message');
    }

    public function testErrorsAreInTheSitesLanguage(): void
    {
        (new SettingsService())->set('languages', 'fr');
        $this->door('public');
        $this->get($this->missingMedia());
        $this->assertResponseCode(404);
        $this->assertResponseContains('<html lang="fr">');
        $this->assertResponseContains('<h1 class="page-title">Page introuvable</h1>');
        $this->assertSame('en_US', I18n::getLocale(), 'back to the app\'s');
        $this->door('admin');
        $this->get($this->missingMedia());
        $this->assertResponseNotContains('introuvable');
    }

    public function testAdminDoorKeepsItsOwnErrorPage(): void
    {
        $this->door('admin');
        $this->get($this->missingMedia());
        $this->assertResponseCode(404);
        $this->assertResponseNotContains('<header class="site-header"');
    }

    public function testDebugKeepsCakePhpsDeveloperPage(): void
    {
        Configure::write('debug', true);
        $this->door('public');
        $this->get($this->missingMedia());
        $this->assertResponseCode(404);
        $this->assertResponseNotContains('<header class="site-header"');
    }

    /**
     * When the themed page itself fails, CakePHP falls back to a "safe" page. That fallback must
     * drop the theme, or it fails again in the same template.
     */
    public function testSafeFallbackDropsTheTheme(): void
    {
        $request = new ServerRequest(['url' => '/missing']);
        $renderer = new class (new NotFoundException(), $request) extends AppExceptionRenderer {
            public function safe(): Response
            {
                $this->controller->viewBuilder()->setTheme('NoSuchTheme');
                // What the renderer has set by the time it falls back.
                $this->controller->set(['message' => 'Not Found', 'url' => '/missing', 'code' => 404]);

                return $this->_outputMessageSafe('error400');
            }

            public function controller(): ErrorController
            {
                $controller = $this->controller;
                assert($controller instanceof ErrorController);

                return $controller;
            }
        };
        $response = $renderer->safe();
        $this->assertNull($renderer->controller()->viewBuilder()->getTheme());
        $this->assertStringNotContainsString('class="site-header"', (string)$response->getBody());
    }
}
