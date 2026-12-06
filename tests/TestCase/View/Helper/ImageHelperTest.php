<?php
declare(strict_types=1);

namespace App\Test\TestCase\View\Helper;

use App\View\AppView;
use App\View\Helper\ImageHelper;
use PHPUnit\Framework\TestCase;

class ImageHelperTest extends TestCase
{
    private ImageHelper $helper;

    protected function setUp(): void
    {
        $this->helper = new ImageHelper(new AppView());
    }

    /**
     * @return array<string, mixed>
     */
    private function image(array $more = []): array
    {
        return $more + [
            'url' => '/m/abc/shot.png',
            'srcset' => '/m/abc/shot-480.webp 480w, /m/abc/shot-960.webp 960w',
            'fallbackSrcset' => '/m/abc/shot-480.png 480w, /m/abc/shot-960.png 960w, /m/abc/shot.png 1600w',
            'width' => 1600,
            'height' => 900,
            'alt' => 'The "ride" screen & more',
            'focalX' => 0.25,
            'focalY' => 0.5,
        ];
    }

    public function testPictureWithWebpVariants(): void
    {
        $html = $this->helper->picture($this->image(), ['class' => 'img-fluid', 'sizes' => '50vw']);
        $this->assertSame(
            '<picture><source type="image/webp" srcset="/m/abc/shot-480.webp 480w, /m/abc/shot-960.webp 960w" sizes="50vw">'
            . '<img src="/m/abc/shot.png" alt="The &quot;ride&quot; screen &amp; more" class="img-fluid" loading="lazy" decoding="async"'
            . ' width="1600" height="900" srcset="/m/abc/shot-480.png 480w, /m/abc/shot-960.png 960w, /m/abc/shot.png 1600w"'
            . ' sizes="50vw" style="object-position: 25% 50%"></picture>',
            $html,
        );
    }

    public function testPlainImageWithoutVariants(): void
    {
        $html = $this->helper->picture($this->image(['srcset' => '', 'fallbackSrcset' => '', 'width' => null, 'height' => null]), ['eager' => true]);
        $this->assertStringStartsWith('<img src="/m/abc/shot.png"', $html);
        $this->assertStringContainsString('loading="eager"', $html);
        $this->assertStringNotContainsString('srcset', $html);
        $this->assertStringNotContainsString('width=', $html);
        $this->assertStringNotContainsString('<picture>', $html);
    }

    public function testSizesNeverExceedTheFilesWidth(): void
    {
        $slots = ['(min-width: 1200px)' => 1140, '(min-width: 992px)' => 960];
        $this->assertSame('(min-width: 1200px) 1140px, (min-width: 992px) 960px, 100vw', $this->helper->sizes($this->image(), $slots));
        $this->assertSame('(min-width: 1200px) 700px, (min-width: 992px) 700px, 100vw', $this->helper->sizes($this->image(['width' => 700]), $slots));
        $this->assertSame('(min-width: 1200px) 1140px, (min-width: 992px) 960px, 100vw', $this->helper->sizes($this->image(['width' => null]), $slots));
    }
}
