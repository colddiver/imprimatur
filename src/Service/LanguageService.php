<?php
declare(strict_types=1);

namespace App\Service;

use App\Site\Languages;
use App\Site\SiteStateFactory;

/**
 * Changes to the site's languages (Admin → Settings), refused when they would take published
 * pages off the site or change their addresses.
 */
class LanguageService
{
    public function __construct(private readonly SiteStateFactory $states = new SiteStateFactory())
    {
    }

    /**
     * Why the site can't switch to these languages, or null when it can.
     */
    public function problem(Languages $new): ?string
    {
        $state = $this->states->published();
        $used = [];
        $slugs = [];
        foreach ($state->allNodes() as $node) {
            if (!$node->hasContent()) {
                continue;
            }
            if ($node->language !== null) {
                $used[$node->language] = ($used[$node->language] ?? 0) + 1;
            } elseif ($node->parentId === null) {
                $slugs[$node->slug] = $node->title;
            }
        }
        if ($used !== [] && $new->main() !== $state->languages->main()) {
            return 'The main language can\'t change while there are pages in other languages: their addresses would all change.';
        }
        foreach ($used as $code => $count) {
            if (!$new->has((string)$code)) {
                return sprintf(
                    '%s can\'t be removed: the site has %d page(s) in it. Remove them first.',
                    Languages::name((string)$code),
                    $count,
                );
            }
        }
        foreach ($new->others() as $code) {
            $slug = Languages::slug($code);
            if (isset($slugs[$slug])) {
                return sprintf(
                    '%s pages would live under /%s/, the address of the page "%s". Change that page\'s slug first.',
                    Languages::name($code),
                    $slug,
                    $slugs[$slug],
                );
            }
        }

        return null;
    }
}
