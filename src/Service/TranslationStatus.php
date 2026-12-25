<?php
declare(strict_types=1);

namespace App\Service;

use App\Site\SiteNode;
use App\Site\SiteState;
use Cake\Datasource\FactoryLocator;

/**
 * Which translations are behind the page they translate. Each revision of a translation records
 * the original's revision it was made from; it is outdated when the original's texts have changed
 * since. A change of address, layout or tags alone isn't something to translate.
 */
class TranslationStatus
{
    /**
     * The original's texts, by the field's name for people.
     */
    public const TEXTS = [
        'title' => 'title',
        'body' => 'content',
        'excerpt' => 'excerpt',
        'meta_description' => 'meta description',
    ];

    /**
     * The outdated translations of a state of the site (or $nodeId alone), with what changed in
     * their original: its text then and now, by field.
     *
     * @return array<int, array<string, array{old: string, new: string}>>
     */
    public function outdated(SiteState $state, ?int $nodeId = null): array
    {
        $behind = [];
        foreach ($nodeId === null ? $state->allNodes() : array_filter([$state->node($nodeId)]) as $node) {
            $original = $node->translationOf === null ? null : $state->node($node->translationOf);
            if (
                $original !== null && $original->hasContent() && $node->hasContent()
                && $node->translatedRevisionId !== null && $node->translatedRevisionId !== $original->revisionId
            ) {
                $behind[$node->id] = [$node->translatedRevisionId, $original];
            }
        }
        if ($behind === []) {
            return [];
        }

        $then = FactoryLocator::get('Table')->get('Revisions')->find()
            ->where(['id IN' => array_values(array_unique(array_column($behind, 0)))])
            ->all()->indexBy('id')->toArray();
        $outdated = [];
        foreach ($behind as $id => [$revisionId, $original]) {
            $changes = [];
            foreach (self::texts($original) as $field => $new) {
                $old = isset($then[$revisionId]) ? (string)$then[$revisionId]->get($field) : $new;
                if ($old !== $new) {
                    $changes[$field] = ['old' => $old, 'new' => $new];
                }
            }
            if ($changes !== []) {
                $outdated[$id] = $changes;
            }
        }

        return $outdated;
    }

    /**
     * What changed, for people: "title, content".
     *
     * @param array<string, mixed> $changes
     */
    public static function names(array $changes): string
    {
        return implode(', ', array_intersect_key(self::TEXTS, $changes));
    }

    /**
     * @return array<string, string>
     */
    private static function texts(SiteNode $node): array
    {
        return [
            'title' => $node->title,
            'body' => $node->body,
            'excerpt' => (string)$node->excerpt,
            'meta_description' => (string)$node->metaDescription,
        ];
    }
}
