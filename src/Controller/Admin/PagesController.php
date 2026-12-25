<?php
declare(strict_types=1);

namespace App\Controller\Admin;

use App\Markdown\ComponentRegistry;
use App\Payment\PriceCatalog;
use App\Service\ChangesetException;
use App\Service\LineDiff;
use App\Service\TranslationStatus;
use App\Site\PagePatterns;
use App\Site\SiteNode;
use App\Site\SiteState;
use App\Site\SiteStateFactory;
use App\Theme\ThemeRegistry;
use Cake\Http\Exception\NotFoundException;
use Cake\Http\Response;
use stdClass;

/**
 * The page tree and the page editor. Every edit goes into the current changeset.
 */
class PagesController extends AdminController
{
    public function index(): void
    {
        $changeset = $this->currentChangeset();
        $factory = new SiteStateFactory();
        $state = $changeset ? $factory->forChangeset((int)$changeset->get('id')) : $factory->published();
        $changed = [];
        if ($changeset) {
            $items = $this->fetchTable('ChangesetItems')->find()->where(['changeset_id' => $changeset->get('id')])->all();
            foreach ($items as $item) {
                if ($item->get('target_id') !== null && in_array($item->get('kind'), ['revision', 'move', 'delete'], true)) {
                    $changed[(int)$item->get('target_id')][] = (string)$item->get('kind');
                }
            }
        }
        $this->set('tree', $this->tree($state, null));
        $this->set('changed', $changed);
        $this->set('live', $factory->published());
        $this->set('outdated', (new TranslationStatus())->outdated($state));
        $this->set('state', $state);
    }

    public function edit(?string $id = null): ?Response
    {
        $nodeId = $id === null ? null : (int)$id;
        $changeset = $this->currentChangeset();
        $factory = new SiteStateFactory();
        $state = $changeset ? $factory->forChangeset((int)$changeset->get('id')) : $factory->published();

        if ($nodeId !== null && $state->node($nodeId) === null) {
            throw new NotFoundException();
        }

        if ($this->request->is(['post', 'put'])) {
            $data = $this->request->getData();
            $fields = array_intersect_key($data, array_flip(['title', 'slug', 'body', 'excerpt', 'meta_description', 'layout']));
            if ($nodeId === null) {
                $fields['type'] = ($data['type'] ?? '') === 'post' ? 'post' : 'page';
                $fields['language'] = $data['language'] ?? null;
                if (!empty($data['translation_of'])) {
                    // Its parent is the translation of the original's parent (ChangesetService).
                    $fields['translation_of'] = $data['translation_of'];
                } else {
                    $fields['parent_id'] = $data['parent_id'] ?? null;
                }
            }
            $fields['matches_original'] = !empty($data['matches_original']);
            $isPost = $nodeId === null ? $fields['type'] === 'post' : $state->node($nodeId)?->type === 'post';
            if ($isPost) {
                // The form's date and time are UTC, like every stored date.
                $fields['post_date'] = trim((string)($data['post_date'] ?? ''));
                $fields['tags'] = array_values(array_filter(array_map('trim', explode(',', (string)($data['tags'] ?? '')))));
            }
            $changeset = $this->workingChangeset($nodeId === null ? 'New page: ' . trim((string)($data['title'] ?? '')) : 'Edit pages');
            try {
                $result = $this->changesets->savePage((int)$changeset->get('id'), $nodeId, $fields, $this->author());
            } catch (ChangesetException $e) {
                $this->Flash->error($e->getMessage() . ' ' . $this->errorText($e->errors));
                $this->set('page', $data + ['id' => $nodeId]);
                $this->setFormVars($state, $nodeId);

                return null;
            }
            $this->Flash->success('Saved in the changeset. Preview it, or keep editing.');

            return $this->redirect('/admin/pages/' . $result['node_id']);
        }

        $node = $nodeId === null ? null : $state->node($nodeId);
        // A new page may start from a pattern: its Markdown and layout, to fill in.
        $pattern = $node === null ? PagePatterns::get((string)$this->request->getQuery('pattern')) : null;
        $this->set('pattern', $pattern === null ? null : (string)$this->request->getQuery('pattern'));
        $newPost = $node === null && $this->request->getQuery('type') === 'post';
        $articles = $newPost && in_array('article', ThemeRegistry::active()->layouts, true);
        $this->set('page', $node === null
            ? ['id' => null, 'title' => '', 'slug' => '', 'body' => $pattern['markdown'] ?? '', 'excerpt' => '', 'meta_description' => '',
                'layout' => $pattern['layout'] ?? ($articles ? 'article' : 'default'),
                'parent_id' => $this->request->getQuery('parent'), 'type' => $newPost ? 'post' : 'page',
                'post_date' => $newPost ? gmdate('Y-m-d H:i') : null, 'tags' => []]
            : ['id' => $node->id, 'title' => $node->title, 'slug' => $node->slug, 'body' => $node->body, 'excerpt' => $node->excerpt,
                'meta_description' => $node->metaDescription, 'layout' => $node->layout, 'parent_id' => $node->parentId,
                'type' => $node->type, 'post_date' => $node->postDate !== null ? substr($node->postDate, 0, 16) : null,
                'tags' => $node->tags]);
        $original = $node === null ? $state->node((int)$this->request->getQuery('translation_of')) : null;
        if ($original !== null && $original->hasContent()) {
            $this->set('page', $this->translationForm($original, (string)$this->request->getQuery('language')));
        }
        $this->setFormVars($state, $nodeId);

        return null;
    }

    /**
     * The form for a page's new translation: the original's texts, to translate in place.
     *
     * @return array<string, mixed>
     */
    private function translationForm(SiteNode $original, string $language): array
    {
        return ['id' => null, 'title' => $original->title, 'slug' => $original->slug, 'body' => $original->body,
            'excerpt' => $original->excerpt, 'meta_description' => $original->metaDescription, 'layout' => $original->layout,
            'parent_id' => null, 'type' => $original->type,
            'post_date' => $original->postDate !== null ? substr($original->postDate, 0, 16) : null, 'tags' => $original->tags,
            'language' => $language, 'translation_of' => $original->id];
    }

    public function move(string $id): ?Response
    {
        $nodeId = (int)$id;
        $changeset = $this->currentChangeset();
        $factory = new SiteStateFactory();
        $state = $changeset ? $factory->forChangeset((int)$changeset->get('id')) : $factory->published();
        $node = $state->node($nodeId) ?? throw new NotFoundException();

        if ($this->request->is('post')) {
            $changeset = $this->workingChangeset('Reorganize pages');
            $parent = $this->request->getData('parent_id');
            try {
                $this->changesets->move(
                    (int)$changeset->get('id'),
                    $nodeId,
                    $parent === '' || $parent === null ? null : (int)$parent,
                    (int)$this->request->getData('position'),
                );
            } catch (ChangesetException $e) {
                return $this->failed($e, '/admin/pages/' . $nodeId . '/move');
            }
            $this->Flash->success('Move saved in the changeset.');

            return $this->redirect('/admin/pages');
        }

        $this->set('node', $node);
        $this->set('parents', $this->parentOptions($state, $nodeId));

        return null;
    }

    /**
     * Drag and drop in the page tree: the new order of the pages under one parent, as JSON
     * ({parent_id, order: [ids]}). Answers JSON; the page reloads to show the result.
     */
    public function arrange(): Response
    {
        $this->request->allowMethod('post');
        $parent = $this->request->getData('parent_id');
        $order = array_values(array_map('intval', (array)$this->request->getData('order')));
        try {
            $changeset = $this->workingChangeset('Reorganize pages');
            $this->changesets->arrange(
                (int)$changeset->get('id'),
                $parent === null || $parent === '' ? null : (int)$parent,
                $order,
            );
            $body = ['ok' => true];
            $status = 200;
        } catch (ChangesetException $e) {
            $body = ['ok' => false, 'error' => $e->getMessage()];
            $status = 422;
        }

        return $this->response->withStatus($status)->withType('application/json')
            ->withStringBody((string)json_encode($body));
    }

    public function delete(string $id): ?Response
    {
        $this->request->allowMethod('post');
        $changeset = $this->workingChangeset('Remove pages');
        try {
            $this->changesets->deletePage((int)$changeset->get('id'), (int)$id);
            $this->Flash->success('Removal saved in the changeset. The page stays live until it is published.');
        } catch (ChangesetException $e) {
            return $this->failed($e, '/admin/pages');
        }

        return $this->redirect('/admin/pages');
    }

    private function setFormVars(SiteState $state, ?int $nodeId): void
    {
        $this->set('patterns', array_map(fn(array $p): string => $p['title'], PagePatterns::PATTERNS));
        $this->set('parents', $this->parentOptions($state, $nodeId));
        $this->set('languages', $state->languages);
        $node = $nodeId === null ? null : $state->node($nodeId);
        $this->set('language', $node === null ? null : $state->language($node));
        // Drafts too: a version under a page that isn't on the site yet is still that translation.
        $versions = [];
        $group = $node === null ? null : SiteState::translationGroup($node);
        foreach ($state->allNodes() as $other) {
            if ($other->hasContent() && SiteState::translationGroup($other) === $group) {
                $versions[$state->language($other)] ??= $other->id;
            }
        }
        $this->set('versions', $versions);
        $outdated = $versions === [] ? [] : (new TranslationStatus())->outdated($state);
        $this->set('outdated', $outdated);
        $this->set('original', $node?->translationOf === null ? null : $state->node($node->translationOf));
        // What changed in this translation's original, to bring it up to date.
        $this->set('originalChanges', array_map(
            fn(array $texts): array => LineDiff::compact(LineDiff::lines($texts['old'], $texts['new'])),
            $nodeId === null ? [] : $outdated[$nodeId] ?? [],
        ));
        $this->set('layouts', ThemeRegistry::active()->layoutDescriptions());
        $this->set('components', ComponentRegistry::COMPONENTS);
        $this->set('path', $nodeId === null ? null : $state->path($nodeId));
        $this->set('pagesForLinks', array_map(
            fn($n): array => ['id' => $n->id, 'title' => $n->title, 'path' => $state->path($n->id)],
            $state->visibleNodes(),
        ));
        $this->set('mediaNames', array_keys($state->allMedia()));

        // What the WYSIWYG editor needs: components to build forms from, pages to link to, and
        // the library with previews (the version this changeset sees, draft or live).
        $media = [];
        foreach ($state->allMedia() as $name => $item) {
            $media[$name] = [
                'url' => '/admin/media/' . $item->versionId,
                'alt' => (string)$item->texts($node?->language)['alt'],
                'image' => $item->isImage(),
            ];
        }
        $this->set('editorContext', [
            'components' => ComponentRegistry::COMPONENTS,
            'pages' => array_map(
                fn($n): array => ['id' => $n->id, 'title' => $n->title, 'path' => $state->path($n->id)],
                $state->visibleNodes(),
            ),
            'media' => $media === [] ? new stdClass() : $media,
            'prices' => array_values(array_map(
                fn($price): array => ['key' => $price->key, 'label' => $price->productName . ' · ' . $price->amountText()],
                (new PriceCatalog())->all(),
            )),
        ]);
        $this->set('editorBuilt', is_file(WWW_ROOT . 'js' . DS . 'admin' . DS . 'editor' . DS . 'editor.js'));
    }

    /**
     * @return array<int|string, string> id => indented title, excluding the node and its subtree.
     */
    private function parentOptions(SiteState $state, ?int $exclude): array
    {
        $options = ['' => '(top level)'];
        $walk = function (?int $parent, int $depth) use (&$walk, &$options, $state, $exclude): void {
            $children = array_filter($state->allNodes(), fn($n) => $n->parentId === $parent && $n->hasContent());
            usort($children, fn($a, $b) => [$a->position, $a->id] <=> [$b->position, $b->id]);
            foreach ($children as $child) {
                if ($child->id === $exclude) {
                    continue;
                }
                $options[(string)$child->id] = str_repeat('— ', $depth) . $child->title;
                $walk($child->id, $depth + 1);
            }
        };
        $walk(null, 0);

        return $options;
    }

    /**
     * Every node with content (visible or not) as a nested tree.
     *
     * @return list<array{node: \App\Site\SiteNode, children: list<mixed>}>
     */
    private function tree(SiteState $state, ?int $parent): array
    {
        $children = array_filter($state->allNodes(), fn($n) => $n->parentId === $parent && ($n->hasContent() || $n->deleted));
        usort($children, fn($a, $b) => [$a->position, $a->id] <=> [$b->position, $b->id]);

        return array_map(fn($n): array => ['node' => $n, 'children' => $this->tree($state, $n->id)], $children);
    }

    /**
     * @param array<string, mixed> $errors
     */
    private function errorText(array $errors): string
    {
        $out = [];
        foreach ($errors as $field => $messages) {
            $out[] = $field . ': ' . implode(', ', array_map('strval', (array)$messages));
        }

        return implode('; ', $out);
    }
}
