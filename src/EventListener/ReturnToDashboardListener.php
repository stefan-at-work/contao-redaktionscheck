<?php

declare(strict_types=1);

namespace StefanAtWork\RedaktionscheckBundle\EventListener;

use StefanAtWork\RedaktionscheckBundle\Controller\DashboardController;
use StefanAtWork\RedaktionscheckBundle\Scan\Filter;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Event\ResponseEvent;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * If a record has been opened from the dashboard, the links "Go back" and "Save and
 * close" lead back to the same list. Contao always uses the parent record otherwise.
 */
#[AsEventListener]
final class ReturnToDashboardListener
{
    public const PARAMETER = 'redaktionscheck';

    public function __construct(
        private readonly UrlGeneratorInterface $urlGenerator,
        private readonly TranslatorInterface $translator,
    ) {
    }

    public function __invoke(ResponseEvent $event): void
    {
        $request = $event->getRequest();
        $origin = $request->query->all()[self::PARAMETER] ?? null;

        if (!$event->isMainRequest() || 'contao_backend' !== $request->attributes->get('_route') || !\is_string($origin)) {
            return;
        }

        $response = $event->getResponse();

        if ($request->isMethod('POST') && $request->request->has('saveNclose') && $response->isRedirect()) {
            $response->headers->set('Location', $this->createUrl($origin));
        } elseif (Response::HTTP_OK === $response->getStatusCode() && str_starts_with($response->headers->get('Content-Type') ?? 'text/html', 'text/html')) {
            $this->replaceBackLink($response, $this->createUrl($origin));
        }
    }

    private function createUrl(string $origin): string
    {
        parse_str($origin, $query);

        $request = new Request($query);
        $parameters = Filter::fromRequest($request)->toQuery();

        if (($page = (int) ($query['page'] ?? 1)) > 1) {
            $parameters['page'] = $page;
        }

        // Without parameters the dashboard would use the last filter
        $parameters = $parameters ?: ['reset' => 1];

        if (\is_string($query['subject'] ?? null) && preg_match('/^[a-z]+-\d+$/D', $query['subject'])) {
            $parameters['_fragment'] = 'rc-'.$query['subject'];
        }

        return $this->urlGenerator->generate(DashboardController::ROUTE, $parameters);
    }

    private function replaceBackLink(Response $response, string $url): void
    {
        $content = $response->getContent();

        if (false === $content) {
            return;
        }

        $label = htmlspecialchars($this->translator->trans('action.back', [], 'redaktionscheck'));

        $content = preg_replace_callback(
            '~<a\b[^>]*\bclass="[^"]*\bheader_back\b[^>]*>.*?</a>~s',
            static function (array $match) use ($url, $label): string {
                $link = (string) preg_replace('/\shref="[^"]*"/', ' href="'.htmlspecialchars($url).'"', $match[0]);
                $link = (string) preg_replace('/\stitle="[^"]*"/', '', $link);

                return preg_replace('~>.*</a>$~s', '>'.$label.'</a>', $link) ?? $match[0];
            },
            $content,
        );

        if (null !== $content) {
            $response->setContent($content);
        }
    }
}
