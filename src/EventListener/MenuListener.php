<?php

declare(strict_types=1);

namespace StefanAtWork\RedaktionscheckBundle\EventListener;

use Contao\CoreBundle\Event\MenuEvent;
use StefanAtWork\RedaktionscheckBundle\Controller\DashboardController;
use StefanAtWork\RedaktionscheckBundle\RedaktionscheckBundle;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;

/**
 * Links the module in the navigation to the dashboard. Contao has already added it if
 * the user has access. The low priority makes sure that this runs afterwards.
 */
#[AsEventListener(priority: -10)]
final class MenuListener
{
    public function __construct(
        private readonly UrlGeneratorInterface $urlGenerator,
        private readonly RequestStack $requestStack,
    ) {
    }

    public function __invoke(MenuEvent $event): void
    {
        $tree = $event->getTree();

        if ('mainMenu' !== $tree->getName() || !$node = $tree->getChild('content')?->getChild(RedaktionscheckBundle::MODULE)) {
            return;
        }

        $node->setUri($this->urlGenerator->generate(DashboardController::ROUTE));
        $node->setCurrent(DashboardController::ROUTE === $this->requestStack->getCurrentRequest()?->attributes->get('_route'));
    }
}
