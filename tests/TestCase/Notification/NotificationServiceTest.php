<?php
declare(strict_types=1);

namespace App\Test\TestCase\Notification;

use App\Notification\NotificationService;
use App\Notification\TelegramChannel;
use App\Service\SettingsService;
use App\Test\TestCase\ContentTestCase;
use Cake\Core\Configure;
use Cake\Datasource\FactoryLocator;
use Cake\Http\TestSuite\HttpClientTrait;
use Cake\TestSuite\EmailTrait;
use Psr\Http\Message\RequestInterface;
use RuntimeException;

class NotificationServiceTest extends ContentTestCase
{
    use EmailTrait;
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

    public function testByDefaultEverythingGoesToTelegramOnly(): void
    {
        Configure::write('Imprimatur.mail.enabled', true);
        (new SettingsService())->set('contact_email', 'owner@example.test');
        $this->telegramAnswers(200);
        $cs = (int)$this->changesets->create('Anything', null, $this->author)->get('id');

        $this->service()->changesetSubmitted($cs);
        $this->service()->payment('New tip', '€5.00', 'tip', true);

        $this->assertCount(2, $this->sent);
        $this->assertNoMailSent();
    }

    public function testEachEventGoesWhereSettingsSay(): void
    {
        Configure::write('Imprimatur.mail.enabled', true);
        $settings = new SettingsService();
        $settings->set('site_name', 'Example');
        $settings->set('contact_email', 'owner@example.test');
        $settings->set('notify_review', 'email');
        $settings->set('notify_published', '');
        $settings->set('notify_payment', 'email,telegram');
        $this->telegramAnswers(200);
        $this->publishBasicSite();
        $published = (int)FactoryLocator::get('Table')->get('Changesets')->find()->first()?->get('id');
        $cs = (int)$this->changesets->create('New pricing page', null, $this->author)->get('id');

        $this->service()->changesetSubmitted($cs);
        $this->assertSame([], $this->sent, 'review: email only');
        $this->assertMailCount(1);
        $this->assertMailSentTo('owner@example.test');
        $this->assertMailSubjectContains('[Example] Ready for review: "New pricing page"');
        $this->assertMailContains('https://admin.example.test/admin/changesets/' . $cs);

        $this->service()->changesetPublished($published, null);
        $this->assertSame([], $this->sent, 'published: off');
        $this->assertMailCount(1);

        $this->service()->payment('New tip', '€5.00', 'tip', true);
        $this->assertCount(1, $this->sent, 'payment: both');
        $this->assertMailCount(2);
        $this->assertMailSubjectContainsAt(1, 'New tip: €5.00');
    }

    public function testEmailNeedsMailAndAnAddress(): void
    {
        $settings = new SettingsService();
        $settings->set('notify_review', 'email');
        $cs = (int)$this->changesets->create('Anything', null, $this->author)->get('id');

        Configure::write('Imprimatur.mail.enabled', false);
        $settings->set('contact_email', 'owner@example.test');
        $this->service()->changesetSubmitted($cs);
        $this->assertNoMailSent();

        Configure::write('Imprimatur.mail.enabled', true);
        $settings->set('contact_email', '');
        $this->assertFalse($this->service()->wants('review', 'email'));
        $this->service()->changesetSubmitted($cs);
        $this->assertNoMailSent();
    }
}
