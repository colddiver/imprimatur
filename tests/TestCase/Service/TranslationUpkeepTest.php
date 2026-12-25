<?php
declare(strict_types=1);

namespace App\Test\TestCase\Service;

use App\Service\ChangesetException;
use App\Service\ChangesetReview;
use App\Service\CheckRunner;
use App\Service\SettingsService;
use App\Service\TranslationStatus;
use App\Site\SiteRenderer;
use App\Site\SiteStateFactory;
use App\Test\TestCase\ContentTestCase;

/**
 * Keeping a site in several languages up to date: translations behind their original, and the alt
 * texts and captions of images in each language.
 */
class TranslationUpkeepTest extends ContentTestCase
{
    private int $apps;
    private int $french;

    protected function setUp(): void
    {
        parent::setUp();
        $this->apps = $this->publishBasicSite()['apps'];
        (new SettingsService())->set('languages', 'en, fr');
        $cs = $this->changeset();
        $this->french = $this->changesets->savePage($cs, null, [
            'title' => 'Applications', 'slug' => 'applications', 'body' => 'Nos applications.', 'meta_description' => 'x',
            'translation_of' => $this->apps, 'language' => 'fr',
        ], $this->author)['node_id'];
        $this->publisher->publish($cs, null);
    }

    private function changeset(): int
    {
        return (int)$this->changesets->create('Changes', null, $this->author)->get('id');
    }

    /**
     * @param array<string, mixed> $data
     */
    private function publishEdit(int $page, array $data): void
    {
        $cs = $this->changeset();
        $this->changesets->savePage($cs, $page, $data, $this->author);
        $this->publisher->publish($cs, null);
    }

    /**
     * @return array<string, array{old: string, new: string}>|null
     */
    private function changes(?int $changeset = null): ?array
    {
        $states = new SiteStateFactory();
        $state = $changeset === null ? $states->published() : $states->forChangeset($changeset);

        return (new TranslationStatus())->outdated($state)[$this->french] ?? null;
    }

    public function testOnlyAChangeOfTextLeavesATranslationBehind(): void
    {
        $this->assertNull($this->changes());
        $this->publishEdit($this->apps, ['layout' => 'wide', 'slug' => 'our-apps']);
        $this->assertNull($this->changes(), 'its layout and address aren\'t translated');
        $this->publishEdit($this->apps, ['body' => 'Our three apps.', 'title' => 'All apps']);
        $this->assertSame([
            'title' => ['old' => 'Apps', 'new' => 'All apps'],
            'body' => ['old' => 'Our apps.', 'new' => 'Our three apps.'],
        ], $this->changes());
        $this->publishEdit($this->apps, ['body' => 'Our apps.', 'title' => 'Apps']);
        $this->assertNull($this->changes(), 'back to the text that was translated');
    }

    public function testItCatchesUpOnlyWhenSomeoneSaysSo(): void
    {
        $this->publishEdit($this->apps, ['body' => 'Our three apps.']);
        $this->publishEdit($this->french, ['title' => 'Nos applications']);
        $this->assertNotNull($this->changes(), 'a typo fixed isn\'t the change translated');
        $cs = $this->changeset();
        $this->changesets->savePage($cs, $this->french, ['matches_original' => true], $this->author);
        $this->assertNull($this->changes($cs));
        $this->assertArrayHasKey('translation', (new ChangesetReview())->items($cs)[0]['fields'], 'the reviewer sees it');
        $this->publisher->publish($cs, null);
        $this->assertNull($this->changes());
    }

    public function testTheChecksNameTheTranslationsLeftBehind(): void
    {
        $warnings = fn(int $cs): string => implode("\n", array_map(
            fn(array $c): string => $c['level'] . ' ' . $c['subject'] . ': ' . $c['message'],
            (new CheckRunner())->run($cs),
        ));
        $cs = $this->changeset();
        $this->changesets->savePage($cs, $this->apps, ['body' => 'Our three apps.'], $this->author);
        $expected = sprintf(
            'warning Page "Applications" (%d): Its original, Page "Apps" (%d), has changed since this translation (content).',
            $this->french,
            $this->apps,
        );
        $this->assertStringContainsString($expected, $warnings($cs));
        $this->changesets->savePage($cs, $this->french, ['body' => 'Nos trois applications.', 'matches_original' => true], $this->author);
        $this->assertStringNotContainsString('has changed since', $warnings($cs));

        // Not this changeset's business.
        $this->publishEdit($this->apps, ['body' => 'Our four apps.']);
        $other = $this->changeset();
        $this->changesets->savePage($other, null, ['title' => 'New', 'slug' => 'new'], $this->author);
        $this->assertStringNotContainsString('has changed since', $warnings($other));
    }

    public function testImagesHaveTheirTextsInEachLanguage(): void
    {
        $cs = $this->changeset();
        $this->media->upload($cs, 'boat', $this->pngFile(20, 20), 'boat.png', ['alt' => 'A boat', 'caption' => 'At sea'], $this->author);
        $body = '![](media:boat)';
        $this->changesets->savePage($cs, $this->apps, ['body' => $body], $this->author);
        $this->changesets->savePage($cs, $this->french, ['body' => $body, 'matches_original' => true], $this->author);
        $missing = 'Image "boat" has no alt text in Français';
        $this->assertStringContainsString($missing, implode(' ', array_column((new CheckRunner())->run($cs), 'message')));

        $this->media->updateMeta($cs, 'boat', ['translations' => ['fr' => ['alt' => 'Un bateau']]], $this->author);
        $this->assertStringNotContainsString($missing, implode(' ', array_column((new CheckRunner())->run($cs), 'message')));
        // A later change of something else keeps them.
        $this->media->updateMeta($cs, 'boat', ['alt' => 'A small boat'], $this->author);
        $this->publisher->publish($cs, null);

        $state = (new SiteStateFactory())->published();
        $html = fn(int $id): string => (new SiteRenderer())->page($state, $state->node($id) ?? $this->fail())->html;
        $this->assertStringContainsString('alt="A small boat"', $html($this->apps));
        $this->assertStringContainsString('alt="Un bateau"', $html($this->french));
        $this->assertStringContainsString('At sea', $html($this->french), 'not translated: the main language\'s');

        $cs = $this->changeset();
        $this->media->updateMeta($cs, 'boat', ['translations' => ['fr' => ['alt' => '']]], $this->author);
        $this->assertSame([], (new SiteStateFactory())->forChangeset($cs)->media('boat')?->translations);
        foreach ([['de' => ['alt' => 'Ein Boot']], ['en' => ['alt' => 'x']], ['fr' => ['alt' => str_repeat('a', 501)]], 'x'] as $bad) {
            try {
                $this->media->updateMeta($cs, 'boat', ['translations' => $bad], $this->author);
                $this->fail('refused: ' . json_encode($bad));
            } catch (ChangesetException $e) {
                $this->assertNotSame('', $e->getMessage());
            }
        }
    }
}
