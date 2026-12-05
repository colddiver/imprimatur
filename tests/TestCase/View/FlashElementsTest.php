<?php
declare(strict_types=1);

namespace App\Test\TestCase\View;

use App\View\AppView;
use Cake\TestSuite\TestCase;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * Flash messages are Bootstrap alerts in the admin's colors, not the CakePHP skeleton's
 * unstyled "message" divs.
 */
class FlashElementsTest extends TestCase
{
    /**
     * @return array<string, array{string, array<string, mixed>, string, string}>
     */
    public static function flashes(): array
    {
        return [
            'success' => ['success', [], 'alert-success', 'status'],
            'error' => ['error', [], 'alert-danger', 'alert'],
            'warning' => ['warning', [], 'alert-warning', 'alert'],
            'info' => ['info', [], 'alert-info', 'status'],
            'default' => ['default', [], 'alert-info', 'status'],
            'default, class error' => ['default', ['class' => 'error'], 'alert-danger', 'alert'],
        ];
    }

    /**
     * @param array<string, mixed> $params
     */
    #[DataProvider('flashes')]
    public function testRendersAsADismissibleAlert(string $element, array $params, string $class, string $role): void
    {
        $html = (new AppView())->element("flash/$element", ['message' => 'Saved <b>now</b>', 'params' => $params]);

        $this->assertMatchesRegularExpression('/class="alert ' . $class . ' alert-dismissible fade show" role="' . $role . '"/', $html);
        $this->assertStringContainsString('data-bs-dismiss="alert"', $html);
        $this->assertStringContainsString('Saved &lt;b&gt;now&lt;/b&gt;', $html, 'escaped');
        $this->assertStringNotContainsString('class="message', $html);
        $this->assertStringNotContainsString('onclick', $html);
    }

    public function testUnescapedWhenAsked(): void
    {
        $html = (new AppView())->element('flash/success', ['message' => 'Saved <b>now</b>', 'params' => ['escape' => false]]);
        $this->assertStringContainsString('Saved <b>now</b>', $html);
    }
}
