<?php

declare(strict_types=1);

namespace StefanAtWork\RedaktionscheckBundle\Tests\EventListener;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use StefanAtWork\RedaktionscheckBundle\EventListener\ReturnToDashboardListener;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Event\ResponseEvent;
use Symfony\Component\HttpKernel\HttpKernelInterface;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Contracts\Translation\TranslatorInterface;

final class ReturnToDashboardListenerTest extends TestCase
{
    private const BACK = '<a class="x" href="/a">A</a><a class="header_back" title="T" href="/contao?do=form&amp;id=1"> Zurück </a>';

    #[DataProvider('origins')]
    public function testReplacesTheBackLink(string|null $origin, string|null $expected): void
    {
        $response = $this->handle(new Response(self::BACK), $origin);

        $this->assertSame(
            null === $expected ? self::BACK : '<a class="x" href="/a">A</a><a class="header_back" href="'.htmlspecialchars($expected).'">action.back</a>',
            $response->getContent(),
        );
    }

    public static function origins(): iterable
    {
        yield 'not from the dashboard' => [null, null];
        yield 'no filter' => ['subject=form-3', '/check?reset=1&_fragment=rc-form-3'];
        yield 'filter' => ['area=form&check=small_text&page=2&subject=form-3', '/check?area=form&check=small_text&page=2&_fragment=rc-form-3'];
        yield 'unknown values' => ['area=x&page=-1&url=https://example.org&subject="><b>', '/check?reset=1'];
    }

    public function testRedirectsAfterSaveAndClose(): void
    {
        $this->assertSame('/check?area=form', $this->handle(new RedirectResponse('/contao'), 'area=form', ['saveNclose' => ''])->headers->get('Location'));
        $this->assertSame('/contao', $this->handle(new RedirectResponse('/contao'), 'area=form', ['save' => ''])->headers->get('Location'));
        $this->assertSame('/contao', $this->handle(new RedirectResponse('/contao'), null, ['saveNclose' => ''])->headers->get('Location'));
    }

    private function handle(Response $response, string|null $origin, array|null $post = null): Response
    {
        $urlGenerator = $this->createStub(UrlGeneratorInterface::class);
        $urlGenerator->method('generate')->willReturnCallback(static fn (string $name, array $parameters): string => '/check?'.http_build_query($parameters));

        $translator = $this->createStub(TranslatorInterface::class);
        $translator->method('trans')->willReturnArgument(0);

        $request = new Request(null === $origin ? [] : ['redaktionscheck' => $origin], $post ?? [], ['_route' => 'contao_backend']);
        $request->setMethod(null === $post ? 'GET' : 'POST');

        (new ReturnToDashboardListener($urlGenerator, $translator))(new ResponseEvent($this->createStub(HttpKernelInterface::class), $request, HttpKernelInterface::MAIN_REQUEST, $response));

        return $response;
    }
}
