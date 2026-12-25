<?php
declare(strict_types=1);

namespace App\Model\Table;

use Cake\ORM\Table;
use Cake\Validation\Validator;

/**
 * Immutable file version of a media asset, stored by SHA-256.
 */
class MediaVersionsTable extends Table
{
    /**
     * @param array<string, mixed> $config The configuration for the Table.
     * @return void
     */
    public function initialize(array $config): void
    {
        parent::initialize($config);
        $this->addBehavior('Timestamp', ['events' => ['Model.beforeSave' => ['created' => 'new']]]);
        $this->getSchema()->setColumnType('translations', 'json');
        $this->belongsTo('MediaAssets');
    }

    /**
     * @param \Cake\Validation\Validator $validator Validator instance.
     * @return \Cake\Validation\Validator
     */
    public function validationDefault(Validator $validator): Validator
    {
        $validator->regex('sha256', '/^[0-9a-f]{64}$/');
        $validator->allowEmptyString('alt')->maxLength('alt', 500);
        $validator->allowEmptyString('caption')->maxLength('caption', 1000);
        $validator->allowEmptyString('original_name');
        $validator->range('focal_x', [0, 1]);
        $validator->range('focal_y', [0, 1]);
        $validator->inList('author_kind', ['user', 'bot', 'system']);

        return $validator;
    }
}
