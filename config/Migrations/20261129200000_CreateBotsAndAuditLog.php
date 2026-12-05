<?php
declare(strict_types=1);

use Migrations\BaseMigration;

/**
 * Bots (agents with API tokens) and the audit log of every write by a person or a bot.
 */
class CreateBotsAndAuditLog extends BaseMigration
{
    public function change(): void
    {
        $this->table('bots')
            ->addColumn('name', 'string', ['limit' => 60])
            ->addColumn('token_hash', 'string', ['limit' => 64])
            ->addColumn('token_hint', 'string', ['limit' => 12])
            ->addColumn('last_used', 'datetime', ['null' => true])
            ->addColumn('last_ip', 'string', ['limit' => 45, 'null' => true])
            ->addColumn('revoked', 'datetime', ['null' => true])
            ->addColumn('created', 'datetime')
            ->addColumn('modified', 'datetime')
            ->addIndex(['name'], ['unique' => true])
            ->addIndex(['token_hash'], ['unique' => true])
            ->create();

        $this->table('audit_log')
            ->addColumn('actor_kind', 'string', ['limit' => 10])
            ->addColumn('actor_id', 'string', ['limit' => 36, 'null' => true])
            ->addColumn('action', 'string', ['limit' => 60])
            ->addColumn('changeset_id', 'integer', ['null' => true])
            ->addColumn('details', 'json', ['null' => true])
            ->addColumn('ip', 'string', ['limit' => 45, 'null' => true])
            ->addColumn('created', 'datetime')
            ->addIndex(['created'])
            ->addIndex(['changeset_id'])
            ->create();
    }
}
