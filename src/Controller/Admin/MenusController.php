<?php
declare(strict_types=1);

namespace App\Controller\Admin;

use App\Service\ChangesetException;
use App\Service\MenuText;
use App\Service\SettingsService;
use App\Site\Languages;
use App\Site\SiteStateFactory;
use App\Theme\ThemeRegistry;
use Cake\Http\Exception\NotFoundException;
use Cake\Http\Response;

/**
 * Editing the menus the theme offers (main, footer), in each of the site's languages. Changes go into the current changeset.
 */
class MenusController extends AdminController
{
    public function edit(string $name): ?Response
    {
        // Each of the theme's menus, and its own version for each other language (main-fr).
        $languages = (new SettingsService())->languages();
        $menus = [];
        foreach ($languages->all() as $code) {
            foreach (ThemeRegistry::active()->menus as $menu) {
                $menus[$languages->menu($menu, $code)] = $code === $languages->main() ? $menu : $menu . ' (' . Languages::name($code) . ')';
            }
        }
        if (!isset($menus[$name])) {
            throw new NotFoundException();
        }
        $changeset = $this->currentChangeset();
        $factory = new SiteStateFactory();
        $state = $changeset ? $factory->forChangeset((int)$changeset->get('id')) : $factory->published();

        if ($this->request->is('post')) {
            $text = (string)$this->request->getData('entries');
            try {
                $entries = MenuText::parse($text);
                $changeset = $this->workingChangeset('Menu changes');
                $this->changesets->setMenu((int)$changeset->get('id'), $name, $entries, $this->author());
                $this->Flash->success('Menu saved in the changeset.');

                return $this->redirect('/admin/menus/' . $name);
            } catch (ChangesetException $e) {
                $this->Flash->error($e->getMessage());
                $this->set('text', $text);
            }
        }

        $this->set('name', $name);
        $this->set('menus', $menus);
        // Shown while a language has no menu of its own.
        $this->set('inherits', $state->menu($name) === [] && !in_array($name, ThemeRegistry::active()->menus, true));
        $this->set('text', $this->viewBuilder()->getVar('text') ?? MenuText::format($state->menu($name)));
        $this->set('pages', array_map(
            fn($n): array => ['id' => $n->id, 'title' => $n->title, 'path' => $state->path($n->id)],
            $state->visibleNodes(),
        ));

        return null;
    }
}
