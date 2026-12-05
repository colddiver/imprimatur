<?php
declare(strict_types=1);

namespace App\Notification;

use Cake\Core\Configure;
use Cake\Http\Client;
use RuntimeException;
use Throwable;

/**
 * Sends plain-text messages to one Telegram chat through the Bot API (TELEGRAM_BOT_TOKEN,
 * TELEGRAM_CHAT_ID). The token never appears in logs or errors.
 */
final class TelegramChannel
{
    public function __construct(
        private readonly string $token,
        private readonly string $chatId,
        private readonly Client $http = new Client(['timeout' => 5]),
    ) {
    }

    /**
     * The configured channel, or null when Telegram isn't set up.
     */
    public static function fromConfig(): ?self
    {
        $token = (string)Configure::read('Imprimatur.telegram.token', '');
        $chat = (string)Configure::read('Imprimatur.telegram.chatId', '');

        return $token === '' || $chat === '' ? null : new self($token, $chat);
    }

    /**
     * @throws \RuntimeException When Telegram refuses the message or can't be reached.
     */
    public function send(string $text): void
    {
        try {
            $response = $this->http->post(
                sprintf('https://api.telegram.org/bot%s/sendMessage', $this->token),
                (string)json_encode([
                    'chat_id' => $this->chatId,
                    'text' => mb_substr($text, 0, 4000),
                    'link_preview_options' => ['is_disabled' => true],
                ]),
                ['type' => 'json'],
            );
        } catch (Throwable $e) {
            throw new RuntimeException('Telegram can\'t be reached: ' . str_replace($this->token, '…', $e->getMessage()), 0);
        }
        if (!$response->isOk()) {
            $body = $response->getJson();
            $reason = is_array($body) ? (string)($body['description'] ?? '') : '';
            throw new RuntimeException(sprintf(
                'Telegram refused the message (%d%s).',
                $response->getStatusCode(),
                $reason !== '' ? ': ' . $reason : '',
            ));
        }
    }
}
