<?php
declare(strict_types=1);

namespace App\Test\TestCase\View\Helper;

use App\View\AppView;
use App\View\Helper\ThemeHelper;
use PHPUnit\Framework\TestCase;

class ThemeHelperTest extends TestCase
{
    public function testColoursBecomeCssVariablesForEachMode(): void
    {
        $helper = new ThemeHelper(new AppView());
        $this->assertSame('', $helper->colorStyle(null));
        $this->assertSame('', $helper->colorStyle(['light' => [], 'dark' => []]));

        $css = $helper->colorStyle([
            'light' => ['--imp-accent' => '#b3261e', '--imp-accent-rgb' => '179, 38, 30'],
            'dark' => ['--imp-accent' => '#c75f5a'],
        ]);
        $this->assertSame(
            "<style>\n:root:not([data-bs-theme=\"dark\"]) {\n    --imp-accent: #b3261e;\n    --imp-accent-rgb: 179, 38, 30;\n}\n"
                . "[data-bs-theme=\"dark\"] {\n    --imp-accent: #c75f5a;\n}\n</style>\n",
            $css,
        );
    }

    public function testNothingButColoursReachesThePage(): void
    {
        $css = (new ThemeHelper(new AppView()))->colorStyle([
            'light' => ['--ok' => '#000000', '--bad' => 'red;}</style><script>', 'bad name' => '#000000'],
            'dark' => [],
        ]);
        $this->assertStringContainsString('--ok: #000000;', $css);
        $this->assertStringNotContainsString('script', $css);
        $this->assertStringNotContainsString('bad', $css);
    }
}
