<?php
declare(strict_types=1);

use Migrations\BaseMigration;

/**
 * Pages in several languages: `language` is a page's language, null for the site's main one (so a
 * site with one language has nothing to set); `translation_of` is the page it translates.
 */
class AddLanguagesToNodes extends BaseMigration
{
    public function change(): void
    {
        $this->table('nodes')
            ->addColumn('language', 'string', ['limit' => 12, 'null' => true])
            ->addColumn('translation_of', 'integer', ['null' => true])
            ->addIndex(['translation_of'])
            ->update();
    }
}
