<?php
declare(strict_types=1);

namespace App\Event;

use Cake\Controller\Controller;
use Cake\Core\Configure;
use Cake\Datasource\EntityInterface;
use Cake\Datasource\FactoryLocator;
use Cake\Event\EventInterface;
use Cake\Event\EventListenerInterface;
use CakeDC\Users\UsersPlugin;

/**
 * After a password change, an emailed reset link can't be used again: CakeDC/Users leaves the
 * token valid until it expires, and the validated account in the session.
 */
class PasswordChangedListener implements EventListenerInterface
{
    /**
     * @return array<string, mixed>
     */
    public function implementedEvents(): array
    {
        return [UsersPlugin::EVENT_AFTER_CHANGE_PASSWORD => 'afterChangePassword'];
    }

    /**
     * @param \Cake\Event\EventInterface<object> $event
     */
    public function afterChangePassword(EventInterface $event): void
    {
        $user = $event->getData('user');
        if ($user instanceof EntityInterface && $user->get('id') !== null) {
            FactoryLocator::get('Table')->get('CakeDC/Users.Users')
                ->updateAll(['token' => null, 'token_expires' => null], ['id' => $user->get('id')]);
        }
        $controller = $event->getSubject();
        if ($controller instanceof Controller) {
            $controller->getRequest()->getSession()->delete((string)Configure::read('Users.Key.Session.resetPasswordUserId'));
        }
    }
}
