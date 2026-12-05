<?php
declare(strict_types=1);

namespace App\Model\Table;

use Cake\ORM\Table;
use Cake\Validation\Validator;

/**
 * One change in a changeset. `payload` holds the new value and the base it started from.
 */
class ChangesetItemsTable extends Table
{
    /**
     * @param array<string, mixed> $config The configuration for the Table.
     * @return void
     */
    public function initialize(array $config): void
    {
        parent::initialize($config);
        $this->addBehavior('Timestamp');
        $this->getSchema()->setColumnType('payload', 'json');
        $this->belongsTo('Changesets');
    }

    /**
     * @param \Cake\Validation\Validator $validator Validator instance.
     * @return \Cake\Validation\Validator
     */
    public function validationDefault(Validator $validator): Validator
    {
        $validator->inList('kind', ['revision', 'move', 'delete', 'menu', 'media', 'redirect']);

        return $validator;
    }
}
