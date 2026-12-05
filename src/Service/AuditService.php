<?php
declare(strict_types=1);

namespace App\Service;

use Cake\Datasource\FactoryLocator;

/**
 * Appends to the audit log: who did what, to which changeset, from where.
 */
class AuditService
{
    /**
     * @param array<string, mixed> $details
     */
    public function record(Author $actor, string $action, ?int $changesetId = null, array $details = [], ?string $ip = null): void
    {
        /** @var \Cake\ORM\Table $log */
        $log = FactoryLocator::get('Table')->get('AuditLog');
        $entry = $log->newEntity([
            'actor_kind' => $actor->kind,
            'actor_id' => $actor->id,
            'action' => mb_substr($action, 0, 60),
            'changeset_id' => $changesetId,
            'details' => $details === [] ? null : $details,
            'ip' => $ip,
        ], ['accessibleFields' => ['*' => true]]);
        $log->saveOrFail($entry);
    }
}
