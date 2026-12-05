<?php
declare(strict_types=1);

namespace App\Service;

use Cake\Datasource\FactoryLocator;

/**
 * Who a changeset's author is, in words: a person's username, "bot <name>" or "system".
 */
final class AuthorNames
{
    public static function of(string $kind, mixed $id): string
    {
        if ($kind === 'bot') {
            $bot = FactoryLocator::get('Table')->get('Bots')->find()->where(['id' => (int)$id])->first();

            return 'bot ' . ($bot?->get('name') ?? $id);
        }
        if ($kind === 'user') {
            $user = FactoryLocator::get('Table')->get('CakeDC/Users.Users')->find()->where(['id' => (string)$id])->first();

            return (string)($user?->get('username') ?? $id);
        }

        return 'system';
    }
}
