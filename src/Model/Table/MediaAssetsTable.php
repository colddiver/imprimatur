<?php
declare(strict_types=1);

namespace App\Model\Table;

use Cake\ORM\RulesChecker;
use Cake\ORM\Table;
use Cake\Validation\Validator;

/**
 * A media file with a stable name. Pages refer to it as `media:<name>`; `published_version_id` is what the public site serves.
 */
class MediaAssetsTable extends Table
{
    /**
     * @param array<string, mixed> $config The configuration for the Table.
     * @return void
     */
    public function initialize(array $config): void
    {
        parent::initialize($config);
        $this->addBehavior('Timestamp');
        $this->hasMany('MediaVersions');
        $this->belongsTo('PublishedVersions', [
            'className' => 'MediaVersions',
            'foreignKey' => 'published_version_id',
        ]);
    }

    /**
     * @param \Cake\Validation\Validator $validator Validator instance.
     * @return \Cake\Validation\Validator
     */
    public function validationDefault(Validator $validator): Validator
    {
        $validator->notEmptyString('name')
            ->maxLength('name', 120)
            ->regex('name', '/^[a-z0-9]+(?:-[a-z0-9]+)*$/', 'Lower-case letters, digits and single dashes.');

        return $validator;
    }

    /**
     * @param \Cake\ORM\RulesChecker $rules The rules object.
     * @return \Cake\ORM\RulesChecker
     */
    public function buildRules(RulesChecker $rules): RulesChecker
    {
        $rules->add($rules->isUnique(['name']), ['errorField' => 'name']);

        return $rules;
    }
}
