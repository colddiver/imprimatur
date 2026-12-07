<?php
declare(strict_types=1);

namespace App\Controller\Admin;

use App\Site\SiteStateFactory;
use Cake\Datasource\FactoryLocator;

/**
 * The admin home: what needs attention (changesets to review, messages to handle), the open
 * changesets and the latest publishes. The full lists are in Changesets and Messages.
 */
class DashboardController extends AdminController
{
    public function index(): void
    {
        $changesets = FactoryLocator::get('Table')->get('Changesets');
        $this->set('inReview', $changesets->find()->where(['state' => 'in_review'])
            ->orderBy(['submitted' => 'DESC'])->limit(8)->all()->toList());
        $this->set('open', $changesets->find()->where(['state' => 'open'])->orderBy(['modified' => 'DESC'])->limit(8)->all()->toList());
        $this->set('openCount', $changesets->find()->where(['state' => 'open'])->count());
        $this->set('published', $changesets->find()->where(['state' => 'published'])
            ->orderBy(['published' => 'DESC'])->limit(5)->all()->toList());
        $this->set('pageCount', count((new SiteStateFactory())->published()->visibleNodes()));
        $this->set('messages', $this->role() === 'admin'
            ? FactoryLocator::get('Table')->get('ContactMessages')->find()
                ->where(['handled IS' => null])->orderBy(['created' => 'DESC'])->limit(5)->all()->toList()
            : []);
    }
}
