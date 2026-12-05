<?php
declare(strict_types=1);

namespace App\Model\Table;

use Cake\ORM\Table;
use Cake\Validation\Validator;

/**
 * A group of draft changes, previewed and published together.
 */
class ChangesetsTable extends Table
{
    /**
     * @param array<string, mixed> $config The configuration for the Table.
     * @return void
     */
    public function initialize(array $config): void
    {
        parent::initialize($config);
        $this->addBehavior('Timestamp');
        $this->hasMany('ChangesetItems', ['dependent' => true]);
    }

    /**
     * @param \Cake\Validation\Validator $validator Validator instance.
     * @return \Cake\Validation\Validator
     */
    public function validationDefault(Validator $validator): Validator
    {
        $validator->notEmptyString('title')->maxLength('title', 255);
        $validator->inList('state', ['open', 'in_review', 'published', 'abandoned']);
        $validator->inList('author_kind', ['user', 'bot', 'system']);

        return $validator;
    }
}
