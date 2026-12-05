<?php
declare(strict_types=1);

namespace App\Service;

use Cake\Datasource\EntityInterface;
use Cake\Datasource\FactoryLocator;
use Cake\I18n\DateTime;
use Cake\ORM\Table;

/**
 * Bot accounts and their API tokens.
 *
 * A token is shown once, when created: `imp_` followed by 48 hex characters. Only its SHA-256
 * is stored, with the first characters kept as a hint so a person can tell tokens apart.
 */
class BotService
{
    public const PREFIX = 'imp_';

    /**
     * @return array{bot: \Cake\Datasource\EntityInterface, token: string}
     */
    public function create(string $name): array
    {
        $token = self::PREFIX . bin2hex(random_bytes(24));
        $bots = $this->table();
        $bot = $bots->newEntity(['name' => trim($name)], ['accessibleFields' => ['name' => true]]);
        $bot->set('token_hash', hash('sha256', $token));
        $bot->set('token_hint', substr($token, 0, 10));
        if (!$bots->save($bot)) {
            throw new ChangesetException('The bot could not be created.', $bot->getErrors());
        }

        return ['bot' => $bot, 'token' => $token];
    }

    /**
     * A new token for an existing bot; the old one stops working.
     */
    public function rotate(int $botId): string
    {
        $token = self::PREFIX . bin2hex(random_bytes(24));
        $bot = $this->table()->get($botId);
        $bot->set('token_hash', hash('sha256', $token));
        $bot->set('token_hint', substr($token, 0, 10));
        $bot->set('revoked', null);
        $this->table()->saveOrFail($bot);

        return $token;
    }

    public function revoke(int $botId): void
    {
        $bot = $this->table()->get($botId);
        $bot->set('revoked', DateTime::now());
        $this->table()->saveOrFail($bot);
    }

    /**
     * The active bot a token belongs to, or null. Records when and from where it was used.
     */
    public function authenticate(string $token, ?string $ip): ?EntityInterface
    {
        if (!str_starts_with($token, self::PREFIX) || strlen($token) !== strlen(self::PREFIX) + 48) {
            return null;
        }
        $bot = $this->table()->find()
            ->where(['token_hash' => hash('sha256', $token), 'revoked IS' => null])
            ->first();
        if ($bot === null) {
            return null;
        }
        $this->table()->updateAll(['last_used' => DateTime::now(), 'last_ip' => $ip], ['id' => $bot->get('id')]);

        return $bot;
    }

    /**
     * @return iterable<\Cake\Datasource\EntityInterface>
     */
    public function all(): iterable
    {
        return $this->table()->find()->orderBy(['name' => 'ASC'])->all();
    }

    private function table(): Table
    {
        /** @var \Cake\ORM\Table */
        return FactoryLocator::get('Table')->get('Bots');
    }
}
