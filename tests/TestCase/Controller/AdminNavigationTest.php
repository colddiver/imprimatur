<?php
declare(strict_types=1);

namespace App\Test\TestCase\Controller;

use App\Service\AdminBadges;
use App\Service\SettingsService;
use App\Test\TestCase\AdminSessionTrait;
use App\Test\TestCase\ContentTestCase;
use Cake\Core\Configure;
use Cake\Datasource\FactoryLocator;
use Cake\I18n\DateTime;
use Cake\TestSuite\IntegrationTestTrait;

/**
 * The admin's frame: the overview at /admin, the changesets at /admin/changesets, the sidebar's
 * sections by role and its badges for what needs attention.
 */
class AdminNavigationTest extends ContentTestCase
{
    use AdminSessionTrait;
    use IntegrationTestTrait;

    protected const TABLES = [
        'ChangesetItems', 'Changesets', 'Publishes', 'Redirects', 'Revisions', 'Nodes',
        'MediaVersions', 'MediaAssets', 'MenuRevisions', 'Menus', 'Settings',
        'ContactMessages', 'Payments',
    ];

    protected function setUp(): void
    {
        parent::setUp();
        FactoryLocator::get('Table')->get('CakeDC/Users.Users')->deleteAll([]);
        Configure::write('Imprimatur.adminUrl', 'https://admin.example.test');
        Configure::write('Imprimatur.adminAllowedNetworks', ['192.0.2.0/24']);
        $this->enableCsrfToken();
        $this->enableSecurityToken();
    }

    private function admin(): void
    {
        $this->_request = [];
        $this->configRequest(['environment' => [
            'IMPRIMATUR_DOOR' => 'admin',
            'REMOTE_ADDR' => '192.0.2.20',
            'HTTP_HOST' => 'admin.example.test',
        ]]);
    }

    private function message(string $text, bool $handled = false): void
    {
        $table = FactoryLocator::get('Table')->get('ContactMessages');
        $table->saveOrFail($table->newEntity([
            'name' => 'A visitor', 'email' => 'visitor@example.com', 'subject' => 'general', 'message' => $text,
            'handled' => $handled ? DateTime::now() : null, 'created' => DateTime::now(),
        ], ['accessibleFields' => ['*' => true]]));
    }

    private function payment(string $stripeId, string $status, string $ago): void
    {
        $table = FactoryLocator::get('Table')->get('Payments');
        $row = $table->newEntity([
            'stripe_id' => $stripeId, 'kind' => 'checkout', 'purpose' => 'tip', 'amount' => 500, 'currency' => 'eur',
            'status' => $status, 'livemode' => false,
        ], ['accessibleFields' => ['*' => true]]);
        $table->saveOrFail($row);
        $table->updateAll(['created' => DateTime::now()->modify($ago)], ['id' => $row->get('id')]);
    }

    public function testOverviewAtAdminAndChangesetsAtTheirOwnAddress(): void
    {
        $this->publishBasicSite();
        $review = (int)$this->changesets->create('Ready one', null, $this->author)->get('id');
        $this->changesets->submit($review);
        $this->changesets->create('Still open', null, $this->author);

        $this->signIn('editor');
        $this->admin();
        $this->get('/admin');
        $this->assertResponseOk();
        $this->assertResponseContains('<h1 class="h3 mb-0">Dashboard</h1>');
        $this->assertResponseContains('Waiting for review');
        $this->assertResponseContains('Ready one');
        $this->assertResponseContains('Still open');
        $this->assertResponseNotContains('Messages to handle', 'editors don\'t see messages');

        $this->admin();
        $this->get('/admin/changesets');
        $this->assertResponseOk();
        $this->assertResponseContains('<h1 class="h3 mb-0">Changesets</h1>');
        $this->assertResponseContains('href="/admin/changesets" class="nav-link active" aria-current="page"');
        $this->assertResponseContains('Recently published');
    }

    public function testAbandoningReturnsToTheChangesets(): void
    {
        $cs = (int)$this->changesets->create('Not needed', null, $this->author)->get('id');
        $this->signIn('editor');
        $this->admin();
        $this->post("/admin/changesets/$cs/abandon");
        $this->assertRedirect('/admin/changesets');
    }

    public function testSidebarSectionsFollowTheRole(): void
    {
        $this->signIn('editor');
        $this->admin();
        $this->get('/admin/pages');
        $this->assertResponseContains('<li class="nav-header">Content</li>');
        $this->assertResponseNotContains('<li class="nav-header">Access</li>');
        $this->assertResponseNotContains('href="/admin/people"');

        $this->signIn('admin');
        $this->admin();
        $this->get('/admin/pages');
        foreach (['Content', 'Visitors', 'Site', 'Access', 'System'] as $section) {
            $this->assertResponseContains('<li class="nav-header">' . $section . '</li>', $section);
        }
        $this->assertResponseContains('href="/admin/audit"');
        $this->assertResponseContains('href="/admin/system"');
    }

    public function testBadgesFlagWhatNeedsAttention(): void
    {
        $ids = $this->publishBasicSite();
        $review = (int)$this->changesets->create('Waiting', null, $this->author)->get('id');
        $this->changesets->submit($review);
        $this->message('First');
        $this->message('Second');
        $this->message('Done', true);
        (new SettingsService())->set('payments_enabled', '1');
        $this->payment('cs_recent', 'paid', '-2 days');
        $this->payment('cs_refunded', 'refunded', '-1 day');
        $this->payment('cs_old', 'paid', '-20 days');
        $this->payment('cs_failed', 'failed', '-1 day');
        $this->payment('cs_pending', 'pending', '-1 day');

        $mine = (int)$this->changesets->create('Mine', null, $this->author)->get('id');
        $this->changesets->savePage($mine, $ids['app'], ['body' => 'Edited.'], $this->author);

        $this->signIn('admin');
        $this->session(['Imprimatur.changeset' => $mine]);
        $this->admin();
        $this->get('/admin');
        $this->assertResponseOk();
        $this->assertResponseContains('1 to review<');
        $this->assertResponseContains('1 edited<', 'the page edited in one\'s changeset');
        $this->assertResponseContains('nav-badge badge rounded-pill text-bg-danger"><span class="visually-hidden">(</span>2<', 'two messages to handle');
        $this->assertResponseContains('2 new<', 'two payments received in the last 7 days');
        $this->assertResponseContains('aria-label="Needs attention: 5"');

        // A month counts the older payment too.
        (new SettingsService())->set('payments_new_period', 'month');
        $this->admin();
        $this->get('/admin/payments');
        $this->assertResponseContains('3 new<');
        $this->assertResponseContains('New: received in the last 30 days');
    }

    public function testEditorsSeeNoMessageOrPaymentCounts(): void
    {
        $this->message('Private');
        (new SettingsService())->set('payments_enabled', '1');
        $this->payment('cs_recent', 'paid', '-1 day');

        $counts = (new AdminBadges())->counts('editor', null, true);
        $this->assertSame(0, $counts['messages']);
        $this->assertSame(0, $counts['payments']);
        $counts = (new AdminBadges())->counts('admin', null, false);
        $this->assertSame(1, $counts['messages']);
        $this->assertSame(0, $counts['payments'], 'payments off: no badge');
    }

    public function testPaymentPeriodIsASetting(): void
    {
        $badges = new AdminBadges();
        $this->assertSame('week', $badges->paymentPeriod(), 'the default');

        $this->signIn('admin');
        $this->admin();
        $this->post('/admin/settings', ['site_name' => 'Example', 'payments_new_period' => 'year']);
        $this->assertRedirect('/admin/settings');
        $this->assertSame('year', (new AdminBadges())->paymentPeriod());

        $this->admin();
        $this->post('/admin/settings', ['site_name' => 'Example', 'payments_new_period' => 'decade']);
        $this->assertSame('week', (new SettingsService())->get('payments_new_period'), 'an unknown period falls back to a week');

        $this->admin();
        $this->get('/admin/settings');
        $this->assertResponseContains('<option value="week" selected>the last 7 days</option>');
    }

    public function testSignInPageUsesTheSignInCard(): void
    {
        $this->admin();
        $this->get('/admin/login');
        $this->assertResponseOk();
        $this->assertResponseContains('class="login-page');
        $this->assertResponseContains('Sign in to manage the site');
        $this->assertResponseNotContains('app-sidebar');
    }
}
