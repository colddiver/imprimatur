<?php
declare(strict_types=1);

namespace App\Test\TestCase\Markdown;

use App\Markdown\ComponentRegistry;
use App\Markdown\MarkdownRenderer;
use App\Markdown\RenderContext;
use App\Markdown\ReviewComponentRenderer;
use App\Site\SiteMedia;
use App\Site\SiteNode;
use App\Site\SiteState;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * The WYSIWYG editor gives back Markdown in its own canonical form (editor/test/fixtures/
 * *.expected.md, checked by the editor's own tests). Here: each form renders to exactly the
 * same HTML as what went in, so opening and saving a page in the editor never changes it.
 */
class EditorRoundTripTest extends TestCase
{
    /**
     * @return array<string, array{string, string}>
     */
    public static function fixtures(): array
    {
        $out = [];
        foreach (glob(ROOT . '/editor/test/fixtures/*.md') ?: [] as $file) {
            if (!str_ends_with($file, '.expected.md')) {
                $out[basename($file)] = [$file, substr($file, 0, -3) . '.expected.md'];
            }
        }

        return $out;
    }

    #[DataProvider('fixtures')]
    public function testEditorOutputRendersTheSame(string $input, string $expected): void
    {
        $this->assertFileExists($expected, 'run UPDATE_EXPECTED=1 npm test in editor/');
        $this->assertSame(
            $this->render((string)file_get_contents($input)),
            $this->render((string)file_get_contents($expected)),
        );
    }

    /**
     * The editor's tests use a copy of the component definitions; it must match.
     */
    public function testEditorTestsKnowTheCurrentComponents(): void
    {
        $this->assertSame(
            ComponentRegistry::COMPONENTS,
            json_decode((string)file_get_contents(ROOT . '/editor/test/fixtures/components.json'), true),
            'regenerate editor/test/fixtures/components.json from ComponentRegistry::COMPONENTS',
        );
    }

    /**
     * Rendered with every component as a labelled box, whitespace between tags evened out.
     */
    private function render(string $markdown): string
    {
        $node = fn(int $id, string $slug): SiteNode => new SiteNode(
            $id,
            'page',
            null,
            $id,
            $id,
            ucfirst($slug),
            $slug,
            '',
            null,
            null,
            'default',
            null,
            null,
            [],
            false,
        );
        $media = [
            'shot' => new SiteMedia(1, 'shot', 1, str_repeat('a', 64), 'png', 'image/png', 1600, 900, 'Screenshot', null, 0.5, 0.5, false),
            'clip' => new SiteMedia(2, 'clip', 2, str_repeat('b', 64), 'mp4', 'video/mp4', null, null, null, null, 0.5, 0.5, false),
        ];
        $state = new SiteState([1 => $node(1, 'home'), 2 => $node(2, 'about')], $media, []);
        $html = (new MarkdownRenderer())->render($markdown, new RenderContext($state, new ReviewComponentRenderer()));

        return trim((string)preg_replace('/\s+/', ' ', $html));
    }
}
