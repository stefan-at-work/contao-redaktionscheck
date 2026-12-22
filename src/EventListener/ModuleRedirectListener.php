<?php

declare(strict_types=1);

namespace StefanAtWork\RedaktionscheckBundle\EventListener;

use StefanAtWork\RedaktionscheckBundle\Controller\DashboardController;
use StefanAtWork\RedaktionscheckBundle\RedaktionscheckBundle;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpKernel\Event\RequestEvent;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;

/**
 * Redirects /contao?do=redaktionscheck to the dashboard, because Contao cannot render
 * a module without tables or a callback.
 */
#[AsEventListener]
final class ModuleRedirectListener
{
    public function __construct(private readonly UrlGeneratorInterface $urlGenerator)
    {
    }

    public function __invoke(RequestEvent $event): void
    {
        $request = $event->getRequest();

        if (
            $event->isMainRequest()
            && 'contao_backend' === $request->attributes->get('_route')
            && RedaktionscheckBundle::MODULE === ($request->query->all()['do'] ?? null)
        ) {
            $event->setResponse(new RedirectResponse($this->urlGenerator->generate(DashboardController::ROUTE)));
        }
    }
}
