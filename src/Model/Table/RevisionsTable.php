<?php
declare(strict_types=1);

namespace App\Model\Table;

use Cake\ORM\Table;
use Cake\Validation\Validator;

/**
 * Immutable content of a node. Never updated; a change is a new revision.
 */
class RevisionsTable extends Table
{
    /**
     * @param array<string, mixed> $config The configuration for the Table.
     * @return void
     */
    public function initialize(array $config): void
    {
        parent::initialize($config);
        $this->addBehavior('Timestamp', ['events' => ['Model.beforeSave' => ['created' => 'new']]]);
        $this->getSchema()->setColumnType('tags', 'json');
        $this->belongsTo('Nodes');
    }

    /**
     * @param \Cake\Validation\Validator $validator Validator instance.
     * @return \Cake\Validation\Validator
     */
    public function validationDefault(Validator $validator): Validator
    {
        $validator->notEmptyString('title')->maxLength('title', 255);
        $validator->notEmptyString('slug')
            ->maxLength('slug', 120)
            ->regex('slug', '/^[a-z0-9]+(?:-[a-z0-9]+)*$/', 'Lower-case letters, digits and single dashes.');
        $validator->allowEmptyString('meta_description')->maxLength('meta_description', 320);
        $validator->allowEmptyString('excerpt');
        $validator->allowEmptyString('body');
        $validator->regex('layout', '/^[a-z][a-z0-9-]{0,39}$/');
        $validator->inList('author_kind', ['user', 'bot', 'system']);

        return $validator;
    }
}
