<?php
declare(strict_types=1);

use Migrations\BaseMigration;

/**
 * The contact form: the messages people send (read in Admin → Messages, deleted after the
 * retention period set in Settings) and its spam guard's short-lived records (rate limits by a
 * keyed hash of the sender's address, and spent proof-of-work challenges). No IP address is
 * stored anywhere.
 */
class CreateContactMessages extends BaseMigration
{
    public function change(): void
    {
        $this->table('contact_messages')
            ->addColumn('name', 'string', ['limit' => 100, 'null' => true])
            ->addColumn('email', 'string', ['limit' => 254])
            ->addColumn('subject', 'string', ['limit' => 20])
            ->addColumn('message', 'text')
            ->addColumn('page_id', 'integer', ['null' => true])
            ->addColumn('handled', 'datetime', ['null' => true])
            ->addColumn('handled_by', 'string', ['limit' => 36, 'null' => true])
            ->addColumn('created', 'datetime')
            ->addIndex(['created'])
            ->addIndex(['handled'])
            ->create();

        // One row per submission attempt, for the per-address rate limit. `client` is a keyed
        // hash (HMAC-SHA-256) of the address, IPv6 cut to its /64; rows go after an hour.
        $this->table('contact_attempts')
            ->addColumn('client', 'string', ['limit' => 64])
            ->addColumn('created', 'datetime')
            ->addIndex(['client', 'created'])
            ->addIndex(['created'])
            ->create();

        // Proof-of-work challenges already used, so each solution is accepted once. Kept until
        // the challenge would have expired anyway.
        $this->table('contact_spent_challenges')
            ->addColumn('hash', 'string', ['limit' => 64])
            ->addColumn('expires', 'datetime')
            ->addIndex(['hash'], ['unique' => true])
            ->addIndex(['expires'])
            ->create();
    }
}
