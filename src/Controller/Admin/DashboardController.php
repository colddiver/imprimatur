<?php
declare(strict_types=1);

namespace App\Controller\Admin;

use App\Site\SiteStateFactory;
use Cake\Datasource\FactoryLocator;

/**
 * The admin home: changesets waiting for review, open ones, and recent publishes.
 */
class DashboardController extends AdminController
{
    public function index(): void
    {
        $changesets = FactoryLocator::get('Table')->get('Changesets');
        $this->set('inReview', $changesets->find()->where(['state' => 'in_review'])->orderBy(['submitted' => 'DESC'])->all());
        $this->set('open', $changesets->find()->where(['state' => 'open'])->orderBy(['modified' => 'DESC'])->all());
        $this->set('published', $changesets->find()->where(['state' => 'published'])->orderBy(['published' => 'DESC'])->limit(15)->all());
        $this->set('pageCount', count((new SiteStateFactory())->published()->visibleNodes()));
    }
}
