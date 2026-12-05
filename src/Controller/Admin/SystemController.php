<?php
declare(strict_types=1);

namespace App\Controller\Admin;

use App\Service\SystemInfoService;

/**
 * System information for Admins: versions, database, data volume, installed packages.
 */
class SystemController extends AdminController
{
    public function index(): void
    {
        $info = new SystemInfoService();
        $this->set('sections', $info->sections());
        $this->set('packages', $info->packages());
    }
}
