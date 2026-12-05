<?php
declare(strict_types=1);

namespace App\Markdown;

use InvalidArgumentException;
use League\CommonMark\Extension\CommonMark\Node\Inline\Image;
use League\CommonMark\Node\Block\Paragraph;
use League\CommonMark\Node\Inline\Newline;
use League\CommonMark\Node\Inline\Text;
use League\CommonMark\Node\Node;
use League\CommonMark\Node\StringContainerHelper;
use League\CommonMark\Renderer\ChildNodeRendererInterface;
use League\CommonMark\Renderer\NodeRendererInterface;

/**
 * Renders directives (components), images from the media library and image-only blocks,
 * handing all markup decisions to the theme's ComponentRendererInterface.
 */
final class ContentRenderers implements NodeRendererInterface
{
    /**
     * @var array<string, int> How often each component appeared so far.
     */
    private array $seen = [];

    public function __construct(private readonly RenderContext $context)
    {
    }

    public function render(Node $node, ChildNodeRendererInterface $childRenderer): string
    {
        return match (true) {
            $node instanceof Directive => $this->directive($node, $childRenderer),
            $node instanceof ImageBlock => $childRenderer->renderNodes($node->children()),
            $node instanceof Image => $this->image($node, $node->parent() instanceof ImageBlock),
            default => throw new InvalidArgumentException('Unsupported node ' . $node::class),
        };
    }

    private function image(Image $node, bool $block): string
    {
        $data = $this->context->resolveMedia($node->getUrl(), true, StringContainerHelper::getChildText($node));
        if ($data === null) {
            return '';
        }
        $data['inline'] = !$block;
        if ($node->getTitle() !== null && $node->getTitle() !== '') {
            $data['caption'] = $node->getTitle();
        }

        return $this->context->components->image($data);
    }

    private function directive(Directive $node, ChildNodeRendererInterface $childRenderer): string
    {
        $diagnostics = $this->context->diagnostics;
        foreach ($node->errors as $error) {
            $diagnostics->error(sprintf('Component "%s": %s', $node->name, $error));
        }

        $definition = ComponentRegistry::get($node->name);
        if ($definition === null) {
            $diagnostics->error(sprintf('Unknown component "%s".', $node->name));

            return $childRenderer->renderNodes($node->children());
        }

        if ($definition['leaf'] !== $node->leaf) {
            $diagnostics->error(sprintf(
                'Component "%s" is written with %s colons but takes %s.',
                $node->name,
                $node->leaf ? 'two' : 'three or more',
                $definition['leaf'] ? 'two (::name, no content)' : 'three (:::name … :::)',
            ));
        }
        $this->seen[$node->name] = ($this->seen[$node->name] ?? 0) + 1;
        if (!empty($definition['once']) && $this->seen[$node->name] === 2) {
            $diagnostics->error(sprintf('Component "%s" can appear only once on a page.', $node->name));
        }
        if ($definition['label'] === 'required' && ($node->label === null || $node->label === '')) {
            $diagnostics->error(sprintf('Component "%s" needs a label: ::%s[Label].', $node->name, $node->name));
        }
        if ($definition['label'] === 'none' && $node->label !== null) {
            $diagnostics->warning(sprintf('Component "%s" ignores its label.', $node->name));
        }
        if (isset($definition['parent'])) {
            $parent = $node->parent();
            if (!$parent instanceof Directive || $parent->name !== $definition['parent']) {
                $diagnostics->error(sprintf('Component "%s" must be inside "%s".', $node->name, $definition['parent']));
            }
        }

        $children = [];
        foreach ($node->children() as $child) {
            if (isset($definition['children']) && (!$child instanceof Directive || $child->name !== $definition['children'])) {
                $diagnostics->error(sprintf('Component "%s" may only contain "%s" components.', $node->name, $definition['children']));
                continue;
            }
            if ($child instanceof Directive) {
                $children[] = [
                    'name' => $child->name,
                    'label' => $child->label,
                    'attributes' => $this->attributes($child),
                    'html' => $childRenderer->renderNodes($child->children()),
                ];
            }
        }

        return $this->context->components->component($node->name, [
            'label' => $node->label,
            'attributes' => $this->attributes($node),
            'html' => $childRenderer->renderNodes($node->children()),
            'images' => !empty($definition['images']) ? $this->images($node) : [],
            'children' => $children,
        ]);
    }

    /**
     * Validates a directive's attributes against the registry and resolves media and links.
     *
     * @return array<string, mixed>
     */
    private function attributes(Directive $node): array
    {
        $definition = ComponentRegistry::get($node->name);
        if ($definition === null) {
            return [];
        }
        $diagnostics = $this->context->diagnostics;
        $resolved = [];

        foreach ($node->attributes as $key => $value) {
            $spec = $definition['attributes'][$key] ?? null;
            if ($spec === null) {
                $diagnostics->error(sprintf('Component "%s" has no attribute "%s".', $node->name, $key));
                continue;
            }
            $resolved[$key] = match ($spec['type']) {
                'enum' => in_array($value, $spec['values'] ?? [], true)
                    ? $value
                    : $this->badEnum($node->name, $key, $value, $spec['values'] ?? []),
                'media' => $this->context->resolveMedia($value, $node->name !== 'video' || $key === 'poster'),
                'link' => $this->context->resolveLink($value),
                'flag' => $this->flag($node->name, $key, $value),
                'price' => $this->context->resolvePrice($value),
                default => mb_substr($value, 0, 200),
            };
        }
        foreach ($definition['attributes'] as $key => $spec) {
            $waived = isset($spec['requiredUnless']) && ($resolved[$spec['requiredUnless']] ?? false) === true;
            if (!empty($spec['required']) && !$waived && !array_key_exists($key, $node->attributes)) {
                $diagnostics->error(sprintf('Component "%s" needs the attribute "%s".', $node->name, $key));
            }
        }

        return $resolved;
    }

    /**
     * A flag is on when written bare (`{disabled}`) or as `disabled=true`, off as `disabled=false`.
     */
    private function flag(string $component, string $key, string $value): ?bool
    {
        return match ($value) {
            '', 'true' => true,
            'false' => false,
            default => $this->badEnum($component, $key, $value, ['true', 'false']),
        };
    }

    /**
     * @param list<string> $allowed
     */
    private function badEnum(string $component, string $key, string $value, array $allowed): null
    {
        $this->context->diagnostics->error(sprintf(
            'Component "%s": %s="%s" is not one of %s.',
            $component,
            $key,
            $value,
            implode(', ', $allowed),
        ));

        return null;
    }

    /**
     * Image data for the images directly inside a component (in image-only blocks or paragraphs).
     *
     * @return list<array<string, mixed>>
     */
    private function images(Directive $node): array
    {
        $images = [];
        foreach ($node->children() as $block) {
            if (!$block instanceof ImageBlock && !$block instanceof Paragraph) {
                continue;
            }
            foreach ($block->children() as $inline) {
                if ($inline instanceof Image) {
                    $data = $this->context->resolveMedia($inline->getUrl(), true, StringContainerHelper::getChildText($inline));
                    if ($data !== null) {
                        if ($inline->getTitle() !== null && $inline->getTitle() !== '') {
                            $data['caption'] = $inline->getTitle();
                        }
                        $images[] = $data;
                    }
                } elseif (!$inline instanceof Newline && !($inline instanceof Text && trim($inline->getLiteral()) === '')) {
                    $this->context->diagnostics->warning(sprintf('Component "%s" holds images only; other text is ignored.', $node->name));
                }
            }
        }

        return $images;
    }
}
