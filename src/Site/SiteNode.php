<?php
declare(strict_types=1);

namespace App\Site;

/**
 * A page or post as it appears in one state of the site (published, or a changeset's preview).
 * Immutable value object; SiteState builds new ones when a changeset overrides fields.
 */
final class SiteNode
{
    /**
     * @param list<string> $tags
     * @param string|null $language Null for the site's main language (SiteState::language()).
     * @param int|null $translationOf The page this one translates.
     * @param int|null $translatedRevisionId The revision of that page this text was made from.
     */
    public function __construct(
        public readonly int $id,
        public readonly string $type,
        public readonly ?int $parentId,
        public readonly int $position,
        public readonly ?int $revisionId,
        public readonly string $title,
        public readonly string $slug,
        public readonly string $body,
        public readonly ?string $excerpt,
        public readonly ?string $metaDescription,
        public readonly string $layout,
        public readonly ?int $ogMediaAssetId,
        public readonly ?string $postDate,
        public readonly array $tags,
        public readonly bool $deleted,
        public readonly ?string $language = null,
        public readonly ?int $translationOf = null,
        public readonly ?int $translatedRevisionId = null,
    ) {
    }

    /**
     * Whether this node has content in this state and isn't deleted. Ancestors aren't checked
     * here; SiteState::isVisible() does that.
     */
    public function hasContent(): bool
    {
        return $this->revisionId !== null && !$this->deleted;
    }

    /**
     * Whether this is a post dated after $now (UTC, "YYYY-MM-DD HH:MM:SS"): a scheduled post,
     * which the live site leaves out until its date.
     */
    public function isScheduledAfter(string $now): bool
    {
        return $this->type === 'post' && $this->postDate !== null && $this->postDate > $now;
    }

    /**
     * @param array<string, mixed> $changes Constructor argument name => new value.
     */
    public function with(array $changes): self
    {
        $args = get_object_vars($this);

        return new self(...array_merge($args, $changes));
    }
}
