<?php
declare(strict_types=1);

namespace App\Theme;

use App\Markdown\ComponentRendererInterface;
use Cake\View\View;

/**
 * Renders components and images with the active theme's element templates:
 * templates/element/components/<name>.php and templates/element/image.php.
 */
final class ThemeComponentRenderer implements ComponentRendererInterface
{
    /**
     * @var array<string, true>
     */
    private array $used = [];

    public function __construct(private readonly View $view)
    {
    }

    /**
     * The components rendered so far, so the theme loads only the scripts a page needs.
     *
     * @return list<string>
     */
    public function used(): array
    {
        return array_keys($this->used);
    }

    /**
     * @inheritDoc
     */
    public function component(string $name, array $data): string
    {
        $this->used[$name] = true;

        return $this->view->element('components/' . $name, $data);
    }

    /**
     * @inheritDoc
     */
    public function image(array $image): string
    {
        return $this->view->element('image', ['image' => $image]);
    }
}
