<?php
declare(strict_types=1);

namespace App\Test\TestCase\Site;

use App\Service\ChangesetException;
use App\Service\CheckRunner;
use App\Service\LanguageService;
use App\Service\SettingsService;
use App\Site\Languages;
use App\Site\SiteLocale;
use App\Site\SiteRenderer;
use App\Site\SiteState;
use App\Site\SiteStateFactory;
use App\Test\TestCase\ContentTestCase;
use Cake\Core\Configure;
use Cake\Datasource\FactoryLocator;
use Cake\I18n\I18n;
use Cake\I18n\Number;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * A site in several languages: codes, addresses, translations, links, menus and search engines.
 */
class LanguagesTest extends ContentTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        Configure::write('Imprimatur.siteUrl', 'https://www.example.test');
    }

    /**
     * The basic site, in English and French, with its home and Apps pages translated.
     *
     * @return array{home: int, apps: int, app: int, accueil: int, applications: int}
     */
    private function publishFrench(): array
    {
        $ids = $this->publishBasicSite();
        (new SettingsService())->set('languages', 'en, fr');
        $cs = $this->changeset();
        $home = $this->translate($cs, $ids['home'], ['title' => 'Accueil', 'body' => "Bienvenue. [Exemple](page:{$ids['app']}), [apps](page:{$ids['apps']})."]);
        $apps = $this->translate($cs, $ids['apps'], ['title' => 'Applications', 'slug' => 'applications', 'body' => 'Nos applications.']);
        $this->publisher->publish($cs, null);

        return $ids + ['accueil' => $home, 'applications' => $apps];
    }

    private function changeset(): int
    {
        return (int)$this->changesets->create('Translations', null, $this->author)->get('id');
    }

    /**
     * @param array<string, mixed> $data
     */
    private function translate(int $cs, int $original, array $data, string $language = 'fr'): int
    {
        $data += ['translation_of' => $original, 'language' => $language, 'meta_description' => 'x'];

        return $this->changesets->savePage($cs, null, $data, $this->author)['node_id'];
    }

    private function published(): SiteState
    {
        return (new SiteStateFactory())->published();
    }

    private function html(int $id): string
    {
        $state = $this->published();
        $node = $state->node($id);
        $this->assertNotNull($node);

        return (new SiteRenderer())->page($state, $node)->html;
    }

    public function testCodes(): void
    {
        $languages = Languages::parse('EN, pt-br;zh-hant fr,fr');
        $this->assertSame(['en', 'pt-BR', 'zh-Hant', 'fr'], $languages->all());
        $this->assertSame('', $languages->prefix('en'));
        $this->assertSame('/pt-br', $languages->prefix('pt-BR'));
        $this->assertSame('pt-BR', $languages->ofPath('/pt-br/sobre/'));
        $this->assertSame('en', $languages->ofPath('/french/'));
        $this->assertSame('Français', Languages::name('fr'));
        $this->assertSame(['en'], Languages::parse('')->all());
    }

    /**
     * @return list<array{string}>
     */
    public static function badCodes(): array
    {
        return [['french'], ['f'], ['xx'], ['../fr'], ['fr_CA']];
    }

    #[DataProvider('badCodes')]
    public function testUnknownCodesAreRefused(string $code): void
    {
        $this->expectException(InvalidArgumentException::class);
        Languages::parse('en, ' . $code);
    }

    public function testASiteWithOneLanguageIsAsBefore(): void
    {
        $ids = $this->publishBasicSite();
        $html = $this->html($ids['apps']);
        $this->assertStringContainsString('<html lang="en">', $html);
        $this->assertStringNotContainsString('hreflang', $html);
        $this->assertStringNotContainsString('language-menu', $html);

        // Its only language can be another one; nothing moves.
        (new SettingsService())->set('languages', 'fr');
        $this->assertSame('/apps/', $this->published()->path($ids['apps']));
        $this->assertStringContainsString('<html lang="fr">', $this->html($ids['apps']));
    }

    public function testTranslationsLiveUnderTheirLanguage(): void
    {
        $ids = $this->publishFrench();
        $state = $this->published();
        $this->assertSame('/', $state->path($ids['home']));
        $this->assertSame('/fr/', $state->path($ids['accueil']), 'the home page\'s translation is a home page');
        $this->assertSame('/fr/applications/', $state->path($ids['applications']));
        $this->assertSame($ids['accueil'], $state->findByPath('/fr')?->id);
        $this->assertSame(['en', 'fr'], array_keys($state->translations($state->node($ids['applications']) ?? $this->fail())));

        $site = $this->data . '/cache/site';
        $this->assertStringContainsString('Bienvenue.', (string)file_get_contents($site . '/fr/index.html'));
        $this->assertStringContainsString('Nos applications.', (string)file_get_contents($site . '/fr/applications/index.html'));
        $this->assertStringContainsString('https://www.example.test/fr/applications/', (string)file_get_contents($site . '/sitemap.xml'));
    }

    public function testPagesLinkToTheirOtherLanguages(): void
    {
        $ids = $this->publishFrench();
        $links = '<link rel="alternate" hreflang="en" href="https://www.example.test/apps/">' . "\n"
            . '    <link rel="alternate" hreflang="x-default" href="https://www.example.test/apps/">' . "\n"
            . '    <link rel="alternate" hreflang="fr" href="https://www.example.test/fr/applications/">';
        $english = $this->html($ids['apps']);
        $this->assertStringContainsString($links, $english);
        $this->assertStringContainsString('href="/fr/applications/" lang="fr" hreflang="fr">Français</a>', $english);
        $french = $this->html($ids['applications']);
        $this->assertStringContainsString('<html lang="fr">', $french);
        $this->assertStringContainsString($links, $french, 'the same on both');
        $this->assertStringContainsString('href="/apps/" lang="en" hreflang="en">English</a>', $french);
        $this->assertStringContainsString('<link rel="canonical" href="https://www.example.test/fr/applications/">', $french);

        // Not translated: no language menu.
        $app = $this->html($ids['app']);
        $this->assertStringNotContainsString('hreflang', $app);
        $this->assertStringNotContainsString('language-menu', $app);
    }

    public function testLinksLeadToTheReadersLanguage(): void
    {
        $ids = $this->publishFrench();
        $home = $this->html($ids['accueil']);
        $this->assertStringContainsString('<a href="/fr/applications/">apps</a>', $home);
        $this->assertStringContainsString('<a href="/apps/example-app/">Exemple</a>', $home, 'the original when there is no translation');

        // A page linking to its own translation means that one.
        $cs = $this->changeset();
        $this->changesets->savePage($cs, $ids['apps'], ['body' => "[En français](page:{$ids['applications']})"], $this->author);
        $this->publisher->publish($cs, null);
        $this->assertStringContainsString('<a href="/fr/applications/">En français</a>', $this->html($ids['apps']));
    }

    public function testMenusFollowTheLanguageUntilItHasItsOwn(): void
    {
        $ids = $this->publishFrench();
        $html = $this->html($ids['accueil']);
        $this->assertMatchesRegularExpression('~class="nav-link" href="/fr/applications/">Applications</a>~', $html);
        $this->assertStringContainsString('site-brand" href="/fr/"', $html, 'the site name leads to the French home page');

        $cs = $this->changeset();
        $this->changesets->setMenu($cs, 'main-fr', [['label' => 'Exemple (en anglais)', 'node_id' => $ids['app']]], $this->author);
        $this->publisher->publish($cs, null);
        $html = $this->html($ids['accueil']);
        $this->assertStringContainsString('href="/apps/example-app/">Exemple (en anglais)</a>', $html);
        $this->assertStringNotContainsString('href="/fr/applications/">Applications</a>', $html);
        $this->assertStringContainsString('href="/apps/">Apps</a>', $this->html($ids['home']), 'the English menu is unchanged');
    }

    public function testTheSitesTextsHaveATranslation(): void
    {
        $ids = $this->publishFrench();
        $settings = new SettingsService();
        $settings->set('site_name', 'Example');
        $settings->set('footer_text', 'All rights reserved');
        $settings->set('site_texts', '{"fr": {"site_name": "Exemple"}}');
        $html = $this->html($ids['applications']);
        $this->assertStringContainsString('<title>Applications · Exemple</title>', $html);
        $this->assertStringContainsString('All rights reserved', $html, 'the main language\'s when there is none');
        $this->assertStringContainsString('<title>Apps · Example</title>', $this->html($ids['apps']));
    }

    public function testAPostsTranslationKeepsItsDateAndGoesUnderTheTranslatedPage(): void
    {
        $ids = $this->publishFrench();
        $cs = $this->changeset();
        $post = $this->changesets->savePage($cs, null, [
            'type' => 'post', 'title' => 'News', 'slug' => 'news', 'parent_id' => $ids['apps'], 'layout' => 'article',
            'post_date' => '2026-12-01 09:00:00', 'meta_description' => 'x',
        ], $this->author)['node_id'];
        $translation = $this->translate($cs, $post, ['title' => 'Nouvelle', 'slug' => 'nouvelle']);
        $this->publisher->publish($cs, null);
        $state = $this->published();
        $this->assertSame('/fr/applications/nouvelle/', $state->path($translation));
        $node = $state->node($translation);
        $this->assertSame(['post', 'article', '2026-12-01 09:00:00'], [$node?->type, $node?->layout, $node?->postDate]);
        $feed = (string)file_get_contents($this->data . '/cache/site/fr/applications/feed.xml');
        $this->assertStringContainsString('xml:lang="fr"', $feed);
        $this->assertStringContainsString('<title>Nouvelle</title>', $feed);
        $this->assertStringNotContainsString('<title>News</title>', $feed);
    }

    public function testFixedTextsDatesAndSizesAreInThePagesLanguage(): void
    {
        $ids = $this->publishFrench();
        $body = "::button[App Store]{href=https://example.com disabled}\n\n::contact-form{privacy=https://example.com/privacy}\n";
        $cs = $this->changeset();
        $this->changesets->savePage($cs, $ids['apps'], ['body' => $body], $this->author);
        $this->changesets->savePage($cs, $ids['applications'], ['body' => $body], $this->author);
        $post = $this->changesets->savePage($cs, null, [
            'type' => 'post', 'title' => 'News', 'slug' => 'news', 'parent_id' => $ids['apps'], 'layout' => 'article',
            'post_date' => '2026-12-01 09:00:00', 'meta_description' => 'x',
        ], $this->author)['node_id'];
        $translation = $this->translate($cs, $post, ['title' => 'Nouvelle', 'slug' => 'nouvelle']);
        $this->publisher->publish($cs, null);

        $french = $this->html($ids['applications']);
        foreach (['Bientôt disponible', 'Aller au contenu', 'Question générale', '>Envoyer</button>'] as $text) {
            $this->assertStringContainsString($text, $french);
        }
        $this->assertStringNotContainsString('Coming soon', $french);
        $this->assertStringContainsString('1 décembre 2026', $this->html($translation));
        $this->assertStringContainsString('aria-label="Fil d’Ariane"', $this->html($translation));

        // English after French: the locale went back.
        $english = $this->html($ids['apps']);
        $this->assertStringContainsString('Coming soon', $english);
        $this->assertStringContainsString('Up to 5,000 characters.', $english);
        $this->assertStringContainsString('December 1, 2026', $this->html($post));
        $this->assertSame('en_US', I18n::getLocale());

        $this->assertSame(['1,5 Mo', '1 octet', '12 octets'], SiteLocale::in('fr-CA', fn(): array => [
            Number::toReadableSize(1500000), Number::toReadableSize(1), Number::toReadableSize(12),
        ]));
        $this->assertStringContainsString('Page introuvable', (new SiteRenderer())->notFound($this->published(), '', null, 'fr'));
        $this->assertSame('Page not found', SiteLocale::in('de', fn(): string => __d('bootstrap_theme', 'Page not found')));
    }

    public function testTheLocaleComesBackAfterAFailure(): void
    {
        try {
            SiteLocale::in('fr', fn() => throw new InvalidArgumentException('x'));
        } catch (InvalidArgumentException) {
            $this->assertSame('en_US', I18n::getLocale());
        }
        $this->assertSame(['en_US', 'pt_BR'], [SiteLocale::of('en'), SiteLocale::of('pt-BR')]);
    }

    public function testATranslationOfATranslationJoinsTheSameGroup(): void
    {
        $ids = $this->publishFrench();
        (new SettingsService())->set('languages', 'en, fr, de');
        $cs = $this->changeset();
        $german = $this->translate($cs, $ids['accueil'], ['title' => 'Startseite'], 'de');
        $state = (new SiteStateFactory())->forChangeset($cs);
        $this->assertSame($ids['home'], $state->node($german)?->translationOf);
        $this->assertSame('/de/', $state->path($german));
        $this->assertSame(['en', 'fr', 'de'], array_keys($state->translations($state->node($ids['home']) ?? $this->fail())));
    }

    public function testWhatCantBeTranslatedIsRefusedWithAReason(): void
    {
        $ids = $this->publishBasicSite();
        (new SettingsService())->set('languages', 'en, fr');
        $cs = $this->changeset();
        $page = ['title' => 'T', 'slug' => 't'];
        $cases = [
            'Translate its parent page' => ['translation_of' => $ids['app'], 'language' => 'fr'],
            'isn\'t in "de"' => ['translation_of' => $ids['apps'], 'language' => 'de'],
            'needs its language' => ['translation_of' => $ids['apps']],
            'already is this page in English' => ['translation_of' => $ids['apps'], 'language' => 'en'],
            'under a page in the same language' => ['parent_id' => $ids['apps'], 'language' => 'fr'],
            'doesn\'t exist' => ['translation_of' => 999999, 'language' => 'fr'],
            'A translation of a page is a page' => ['translation_of' => $ids['apps'], 'language' => 'fr', 'type' => 'post'],
        ];
        $nodes = FactoryLocator::get('Table')->get('Nodes');
        $before = $nodes->find()->count();
        foreach ($cases as $message => $data) {
            try {
                $this->changesets->savePage($cs, null, $page + $data, $this->author);
                $this->fail($message);
            } catch (ChangesetException $e) {
                $this->assertStringContainsString($message, $e->getMessage());
            }
        }
        $this->assertSame($before, $nodes->find()->count(), 'nothing was created');
    }

    public function testASubpageTakesItsParentsLanguageAndStaysInIt(): void
    {
        $ids = $this->publishFrench();
        $cs = $this->changeset();
        $child = $this->changesets->savePage($cs, null, [
            'title' => 'Aide', 'slug' => 'aide', 'parent_id' => $ids['applications'],
        ], $this->author)['node_id'];
        $this->assertSame('/fr/applications/aide/', (new SiteStateFactory())->forChangeset($cs)->path($child));

        $this->expectException(ChangesetException::class);
        $this->expectExceptionMessage('same language');
        $this->changesets->move($cs, $child, $ids['apps'], 10);
    }

    public function testTwoChangesetsCantBothTranslateAPage(): void
    {
        $ids = $this->publishBasicSite();
        (new SettingsService())->set('languages', 'en, fr');
        $first = $this->changeset();
        $second = $this->changeset();
        $this->translate($first, $ids['apps'], ['title' => 'Applications', 'slug' => 'applications']);
        $this->translate($second, $ids['apps'], ['title' => 'Logiciels', 'slug' => 'logiciels']);
        $this->publisher->publish($first, null);
        $errors = array_filter((new CheckRunner())->run($second), fn(array $c): bool => $c['level'] === 'error');
        $this->assertStringContainsString('already is this page in Français', implode(' ', array_column($errors, 'message')));
    }

    public function testAPageCantTakeALanguagesAddress(): void
    {
        $this->publishFrench();
        $cs = $this->changeset();
        $this->changesets->savePage($cs, null, ['title' => 'FR', 'slug' => 'fr'], $this->author);
        $this->assertStringContainsString('/fr/ belongs to', implode(' ', array_column((new CheckRunner())->run($cs), 'message')));
    }

    public function testRevertTakesATranslationOffTheSite(): void
    {
        $ids = $this->publishBasicSite();
        (new SettingsService())->set('languages', 'en, fr');
        $cs = $this->changeset();
        $apps = $this->translate($cs, $ids['apps'], ['title' => 'Applications', 'slug' => 'applications']);
        $publish = $this->publisher->publish($cs, null);
        $this->publisher->publish($this->publisher->revert($publish, $this->author), null);
        $this->assertNull($this->published()->path($apps));
        $this->assertStringNotContainsString('hreflang', $this->html($ids['apps']));
    }

    public function testLanguagesInUseCantBeTakenAway(): void
    {
        $service = new LanguageService();
        $ids = $this->publishBasicSite();
        $this->assertNull($service->problem(Languages::parse('fr')), 'one language: only its name changes');
        $this->assertStringContainsString('address of the page "Apps"', (string)(new LanguageService())->problem($this->languagesWithSlug($ids['apps'])));

        $this->publishFrenchPage($ids['home']);
        $this->assertNull($service->problem(Languages::parse('en, fr, de')));
        $this->assertStringContainsString('can\'t be removed', (string)$service->problem(Languages::parse('en')));
        $this->assertStringContainsString('main language can\'t change', (string)$service->problem(Languages::parse('fr, en')));
    }

    /**
     * Languages whose address the page already has: it is renamed to "de".
     */
    private function languagesWithSlug(int $page): Languages
    {
        $cs = $this->changeset();
        $this->changesets->savePage($cs, $page, ['slug' => 'de'], $this->author);
        $this->publisher->publish($cs, null);

        return Languages::parse('en, de');
    }

    private function publishFrenchPage(int $home): void
    {
        $cs = $this->changeset();
        $this->changesets->savePage($cs, null, ['title' => 'x', 'slug' => 'other'], $this->author);
        (new SettingsService())->set('languages', 'en, fr');
        $this->translate($cs, $home, ['title' => 'Accueil']);
        $this->changesets->savePage($cs, $this->published()->findByPath('/de/')?->id, ['slug' => 'apps'], $this->author);
        $this->publisher->publish($cs, null);
    }
}
