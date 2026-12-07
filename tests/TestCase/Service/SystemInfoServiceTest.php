<?php
declare(strict_types=1);

namespace App\Test\TestCase\Service;

use App\Service\SystemInfoService;
use Cake\Core\Configure;
use Cake\TestSuite\TestCase;

/**
 * The System page's data: versions, the database's migrations, the packages. No secrets.
 */
class SystemInfoServiceTest extends TestCase
{
    public function testSectionsNameTheVersions(): void
    {
        $sections = (new SystemInfoService(connection: 'test'))->sections();
        $this->assertSame(['Imprimatur', 'PHP and CakePHP', 'Database', 'Data volume', 'Front end'], array_keys($sections));
        $this->assertStringStartsWith(PHP_VERSION, $sections['PHP and CakePHP']['PHP']);
        $this->assertSame(Configure::version(), $sections['PHP and CakePHP']['CakePHP']);
        $this->assertStringNotContainsString('unreachable', $sections['Database']['Engine']);
        $this->assertMatchesRegularExpression('/^\d+ applied, none pending; latest \w+ \(\d{14}\)$/', $sections['Database']['Migrations']);
        $this->assertMatchesRegularExpression('/^5\.\d+\.\d+$/', $sections['Front end']['Bootstrap (admin)']);
        $this->assertMatchesRegularExpression('/^4\.\d+\.\d+$/', $sections['Front end']['AdminLTE (admin)']);
        $this->assertMatchesRegularExpression('/^1\.\d+\.\d+$/', $sections['Front end']['Bootstrap Icons (admin)']);
        $this->assertMatchesRegularExpression('/^\d+\.\d+\.\d+$/', $sections['Front end']['@milkdown/kit']);
    }

    public function testVersionComesFromTheImage(): void
    {
        $previous = getenv('APP_VERSION');
        putenv('APP_VERSION=9.8.7');
        $_SERVER['APP_VERSION'] = '9.8.7';
        try {
            $this->assertSame('9.8.7', (new SystemInfoService(connection: 'test'))->sections()['Imprimatur']['Version']);
        } finally {
            unset($_SERVER['APP_VERSION']);
            putenv($previous === false ? 'APP_VERSION' : "APP_VERSION=$previous");
        }
    }

    public function testDirectDependenciesComeFirst(): void
    {
        $packages = (new SystemInfoService())->packages();
        $names = array_column($packages, 'name');
        $this->assertContains('cakephp/cakephp', $names);
        $this->assertNotContains('colddiver/imprimatur', $names);
        $cake = $packages[array_search('cakephp/cakephp', $names, true)];
        $this->assertTrue($cake['direct']);
        $this->assertFalse($cake['dev']);
        $firstIndirect = array_search(false, array_column($packages, 'direct'), true);
        $this->assertNotFalse($firstIndirect);
        $this->assertSame([], array_filter(array_slice($packages, (int)$firstIndirect), fn($p) => $p['direct']));
    }

    public function testNoSecretsAreShown(): void
    {
        $text = json_encode((new SystemInfoService(connection: 'test'))->sections());
        foreach (['SMTP_URL', 'TELEGRAM_BOT_TOKEN', 'password', 'Security.salt'] as $secret) {
            $this->assertStringNotContainsStringIgnoringCase($secret, (string)$text);
        }
        $salt = (string)Configure::read('Security.salt');
        if ($salt !== '') {
            $this->assertStringNotContainsString($salt, (string)$text);
        }
    }
}
