<?php
declare(strict_types=1);

namespace App\Controller\Admin;

use App\Service\ChangesetException;
use App\Service\MenuText;
use App\Site\SiteStateFactory;
use App\Theme\ThemeRegistry;
use Cake\Http\Exception\NotFoundException;
use Cake\Http\Response;

/**
 * Editing the menus the theme offers (main, footer). Changes go into the current changeset.
 */
class MenusController extends AdminController
{
    public function edit(string $name): ?Response
    {
        $menus = ThemeRegistry::active()->menus;
        if (!in_array($name, $menus, true)) {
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
        $this->set('text', $this->viewBuilder()->getVar('text') ?? MenuText::format($state->menu($name)));
        $this->set('pages', array_map(
            fn($n): array => ['id' => $n->id, 'title' => $n->title, 'path' => $state->path($n->id)],
            $state->visibleNodes(),
        ));

        return null;
    }
}
