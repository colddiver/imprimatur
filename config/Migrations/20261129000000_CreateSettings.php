<?php
declare(strict_types=1);

use Migrations\BaseMigration;

/**
 * Site settings (name, contact, later the Stripe allowlist). The first table, so a fresh
 * database is visibly migrated and the health check has something to find.
 *
 * Portable column types only: this schema must run unchanged on SQLite, MariaDB and PostgreSQL.
 */
class CreateSettings extends BaseMigration
{
    public function change(): void
    {
        $this->table('settings')
            ->addColumn('name', 'string', ['limit' => 100, 'null' => false])
            ->addColumn('value', 'json', ['null' => true])
            ->addColumn('modified', 'datetime', ['null' => false])
            ->addIndex(['name'], ['unique' => true])
            ->create();
    }
}
