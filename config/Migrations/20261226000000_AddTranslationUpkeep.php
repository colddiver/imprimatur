<?php
declare(strict_types=1);

use Migrations\BaseMigration;

/**
 * Keeping translations up to date: `translated_revision_id` is the revision of the original page a
 * translation's revision was made from (null for a page that isn't a translation, or when it isn't
 * known); `translations` holds an image's alt text and caption in the site's other languages.
 */
class AddTranslationUpkeep extends BaseMigration
{
    public function change(): void
    {
        $this->table('revisions')
            ->addColumn('translated_revision_id', 'integer', ['null' => true])
            ->update();
        $this->table('media_versions')
            ->addColumn('translations', 'text', ['null' => true])
            ->update();
    }
}
