<?php
declare(strict_types=1);

namespace App\Test\TestCase\Notification;

use App\Notification\NotificationService;
use App\Notification\TelegramChannel;
use App\Test\TestCase\ContentTestCase;
use Cake\Core\Configure;
use Cake\Datasource\FactoryLocator;
use Cake\Http\TestSuite\HttpClientTrait;
use Psr\Http\Message\RequestInterface;
use RuntimeException;

class NotificationServiceTest extends ContentTestCase
{
    use HttpClientTrait;

    private const URL = 'https://api.telegram.org/bot123:secret/sendMessage';

    /**
     * @var list<array<string, mixed>>
     */
    private array $sent = [];

    protected function setUp(): void
    {
        parent::setUp();
        Configure::write('Imprimatur.adminUrl', 'https://admin.example.test');
        Configure::write('Imprimatur.siteUrl', 'https://www.example.test');
        $this->sent = [];
    }

    private function telegramAnswers(int $status, string $body = '{"ok":true}'): void
    {
        $this->mockClientPost(self::URL, $this->newClientResponse($status, ['Content-Type: application/json'], $body), [
            'match' => function (RequestInterface $request): bool {
                $this->sent[] = (array)json_decode((string)$request->getBody(), true);

                return true;
            },
        ]);
    }

    private function service(): NotificationService
    {
        return new NotificationService(new TelegramChannel('123:secret', '42'));
    }

    public function testSubmittedChangesetIsAnnouncedWithItsLink(): void
    {
        $this->telegramAnswers(200);
        $cs = (int)$this->changesets->create('New pricing page', null, $this->author)->get('id');
        $this->changesets->savePage($cs, null, ['title' => 'Pricing', 'slug' => 'pricing', 'body' => 'Prices.'], $this->author);
        $this->changesets->submit($cs);

        $this->service()->changesetSubmitted($cs);

        $this->assertCount(1, $this->sent);
        $this->assertSame('42', $this->sent[0]['chat_id']);
        $text = (string)$this->sent[0]['text'];
        $this->assertStringContainsString('Ready for review: "New pricing page"', $text);
        $this->assertStringContainsString('1 change, no errors', $text);
        $this->assertStringContainsString('https://admin.example.test/admin/changesets/' . $cs, $text);
    }

    public function testPublishedChangesetIsAnnounced(): void
    {
        $this->telegramAnswers(200);
        $this->publishBasicSite();
        $cs = (int)FactoryLocator::get('Table')->get('Changesets')->find()->first()?->get('id');

        $this->service()->changesetPublished($cs, null);

        $this->assertStringContainsString('Published: "Initial site"', (string)$this->sent[0]['text']);
        $this->assertStringContainsString('https://www.example.test/', (string)$this->sent[0]['text']);
    }

    public function testAFailureNeverStopsTheAction(): void
    {
        $this->telegramAnswers(401, '{"ok":false,"description":"Unauthorized"}');
        $cs = (int)$this->changesets->create('Anything', null, $this->author)->get('id');

        $this->service()->changesetSubmitted($cs); // Logged, not thrown.
        $this->assertCount(1, $this->sent);
    }

    public function testTheTestMessageReportsFailures(): void
    {
        $this->telegramAnswers(400, '{"ok":false,"description":"Bad Request: chat not found"}');
        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('chat not found');
        $this->service()->test('alice');
    }

    public function testNothingIsSentWhenTelegramIsNotConfigured(): void
    {
        Configure::write('Imprimatur.telegram', ['token' => '', 'chatId' => '']);
        $service = new NotificationService();
        $this->assertFalse($service->enabled());
        $cs = (int)$this->changesets->create('Anything', null, $this->author)->get('id');
        $service->changesetSubmitted($cs);
        $this->assertSame([], $this->sent);
    }
}
