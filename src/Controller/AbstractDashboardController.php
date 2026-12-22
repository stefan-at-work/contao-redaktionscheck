<?php

declare(strict_types=1);

namespace StefanAtWork\RedaktionscheckBundle\Controller;

use Contao\CoreBundle\Controller\AbstractBackendController as LegacyBackendController;
use Contao\CoreBundle\Controller\Backend\AbstractBackendController;

// Contao has moved its controller in version 5.7. The old one still exists there, but is
// deprecated.
if (class_exists(AbstractBackendController::class)) {
    /**
     * @internal
     */
    abstract class AbstractDashboardController extends AbstractBackendController
    {
    }
} else {
    /**
     * @internal
     */
    abstract class AbstractDashboardController extends LegacyBackendController
    {
    }
}
