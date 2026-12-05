<?php
declare(strict_types=1);

namespace App\Controller\Admin;

/**
 * The audit log, newest first.
 */
class AuditController extends AdminController
{
    public function index(): void
    {
        $this->set('entries', $this->fetchTable('AuditLog')->find()->orderBy(['id' => 'DESC'])->limit(200)->all());
        $this->set('bots', $this->fetchTable('Bots')->find('list', valueField: 'name')->toArray());
        $this->set('people', $this->fetchTable('CakeDC/Users.Users')->find('list', valueField: 'username')->toArray());
    }
}
