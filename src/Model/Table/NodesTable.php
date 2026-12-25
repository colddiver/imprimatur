<?php
declare(strict_types=1);

namespace App\Model\Table;

use Cake\ORM\Table;
use Cake\Validation\Validator;

/**
 * A page or post. Its content lives in immutable revisions; `published_revision_id` points at the live one.
 */
class NodesTable extends Table
{
    /**
     * @param array<string, mixed> $config The configuration for the Table.
     * @return void
     */
    public function initialize(array $config): void
    {
        parent::initialize($config);
        $this->addBehavior('Timestamp');
        $this->hasMany('Revisions');
        $this->belongsTo('PublishedRevisions', [
            'className' => 'Revisions',
            'foreignKey' => 'published_revision_id',
        ]);
        $this->belongsTo('ParentNodes', ['className' => 'Nodes', 'foreignKey' => 'parent_id']);
    }

    /**
     * @param \Cake\Validation\Validator $validator Validator instance.
     * @return \Cake\Validation\Validator
     */
    public function validationDefault(Validator $validator): Validator
    {
        $validator->inList('type', ['page', 'post']);
        $validator->integer('position');
        $validator->allowEmptyString('language')->maxLength('language', 12);

        return $validator;
    }
}
