<?php
declare(strict_types=1);

use Migrations\BaseMigration;

/**
 * The content model: nodes and their immutable revisions, media assets and their immutable
 * versions, menus, changesets, publishes and redirects. See docs/architecture.md, "Data model".
 *
 * Portable column types only. JSON columns are never queried into.
 * Author columns name a person (`user`, a CakeDC/Users UUID), a bot (`bot`) or the system,
 * and its id as a string.
 */
class CreateContentModel extends BaseMigration
{
    public function change(): void
    {
        $this->table('nodes')
            ->addColumn('type', 'string', ['limit' => 20, 'default' => 'page'])
            ->addColumn('parent_id', 'integer', ['null' => true])
            ->addColumn('position', 'integer', ['default' => 0])
            ->addColumn('published_revision_id', 'integer', ['null' => true])
            ->addColumn('deleted', 'datetime', ['null' => true])
            ->addColumn('created', 'datetime')
            ->addColumn('modified', 'datetime')
            ->addIndex(['parent_id', 'position'])
            ->create();

        $this->table('revisions')
            ->addColumn('node_id', 'integer')
            ->addColumn('title', 'string', ['limit' => 255])
            ->addColumn('slug', 'string', ['limit' => 120])
            ->addColumn('body', 'text', ['null' => true])
            ->addColumn('excerpt', 'text', ['null' => true])
            ->addColumn('meta_description', 'string', ['limit' => 320, 'null' => true])
            ->addColumn('layout', 'string', ['limit' => 40, 'default' => 'default'])
            ->addColumn('og_media_asset_id', 'integer', ['null' => true])
            ->addColumn('post_date', 'datetime', ['null' => true])
            ->addColumn('tags', 'json', ['null' => true])
            ->addColumn('author_kind', 'string', ['limit' => 10])
            ->addColumn('author_id', 'string', ['limit' => 36, 'null' => true])
            ->addColumn('created', 'datetime')
            ->addIndex(['node_id'])
            ->create();

        $this->table('media_assets')
            ->addColumn('name', 'string', ['limit' => 120])
            ->addColumn('published_version_id', 'integer', ['null' => true])
            ->addColumn('deleted', 'datetime', ['null' => true])
            ->addColumn('created', 'datetime')
            ->addColumn('modified', 'datetime')
            ->addIndex(['name'], ['unique' => true])
            ->create();

        $this->table('media_versions')
            ->addColumn('media_asset_id', 'integer')
            ->addColumn('sha256', 'string', ['limit' => 64])
            ->addColumn('extension', 'string', ['limit' => 10])
            ->addColumn('mime_type', 'string', ['limit' => 100])
            ->addColumn('size', 'integer')
            ->addColumn('width', 'integer', ['null' => true])
            ->addColumn('height', 'integer', ['null' => true])
            ->addColumn('alt', 'string', ['limit' => 500, 'null' => true])
            ->addColumn('caption', 'string', ['limit' => 1000, 'null' => true])
            ->addColumn('focal_x', 'float', ['default' => 0.5])
            ->addColumn('focal_y', 'float', ['default' => 0.5])
            ->addColumn('original_name', 'string', ['limit' => 255, 'null' => true])
            ->addColumn('author_kind', 'string', ['limit' => 10])
            ->addColumn('author_id', 'string', ['limit' => 36, 'null' => true])
            ->addColumn('created', 'datetime')
            ->addIndex(['media_asset_id'])
            ->addIndex(['sha256'])
            ->create();

        $this->table('menus')
            ->addColumn('name', 'string', ['limit' => 40])
            ->addColumn('published_revision_id', 'integer', ['null' => true])
            ->addColumn('created', 'datetime')
            ->addColumn('modified', 'datetime')
            ->addIndex(['name'], ['unique' => true])
            ->create();

        $this->table('menu_revisions')
            ->addColumn('menu_id', 'integer')
            ->addColumn('items', 'json')
            ->addColumn('author_kind', 'string', ['limit' => 10])
            ->addColumn('author_id', 'string', ['limit' => 36, 'null' => true])
            ->addColumn('created', 'datetime')
            ->addIndex(['menu_id'])
            ->create();

        $this->table('changesets')
            ->addColumn('title', 'string', ['limit' => 255])
            ->addColumn('description', 'text', ['null' => true])
            ->addColumn('state', 'string', ['limit' => 20, 'default' => 'open'])
            ->addColumn('author_kind', 'string', ['limit' => 10])
            ->addColumn('author_id', 'string', ['limit' => 36, 'null' => true])
            ->addColumn('submitted', 'datetime', ['null' => true])
            ->addColumn('published', 'datetime', ['null' => true])
            ->addColumn('published_by', 'string', ['limit' => 36, 'null' => true])
            ->addColumn('created', 'datetime')
            ->addColumn('modified', 'datetime')
            ->addIndex(['state'])
            ->create();

        $this->table('changeset_items')
            ->addColumn('changeset_id', 'integer')
            ->addColumn('kind', 'string', ['limit' => 20])
            ->addColumn('target_id', 'integer', ['null' => true])
            ->addColumn('payload', 'json')
            ->addColumn('created', 'datetime')
            ->addColumn('modified', 'datetime')
            ->addIndex(['changeset_id'])
            ->create();

        $this->table('publishes')
            ->addColumn('changeset_id', 'integer')
            ->addColumn('user_id', 'string', ['limit' => 36, 'null' => true])
            ->addColumn('before_state', 'json')
            ->addColumn('created', 'datetime')
            ->addIndex(['changeset_id'])
            ->create();

        $this->table('redirects')
            ->addColumn('from_path', 'string', ['limit' => 500])
            ->addColumn('node_id', 'integer', ['null' => true])
            ->addColumn('to_url', 'string', ['limit' => 1000, 'null' => true])
            ->addColumn('created', 'datetime')
            ->addIndex(['from_path'], ['unique' => true])
            ->create();
    }
}
