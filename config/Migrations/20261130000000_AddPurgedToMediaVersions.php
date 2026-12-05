<?php
declare(strict_types=1);

use Migrations\BaseMigration;

/**
 * An Admin can delete the file of an old media version to free space. The version row stays
 * (history is never rewritten); `purged` says when its file was deleted.
 */
class AddPurgedToMediaVersions extends BaseMigration
{
    public function change(): void
    {
        $this->table('media_versions')
            ->addColumn('purged', 'datetime', ['null' => true])
            ->update();
    }
}
