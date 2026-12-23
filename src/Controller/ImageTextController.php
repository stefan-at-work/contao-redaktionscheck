<?php

declare(strict_types=1);

namespace StefanAtWork\RedaktionscheckBundle\Controller;

use Contao\CoreBundle\Controller\AbstractController;
use Contao\CoreBundle\Security\ContaoCorePermissions;
use StefanAtWork\RedaktionscheckBundle\Content\UploadDirectory;
use StefanAtWork\RedaktionscheckBundle\ImageText\ImageTextCollector;
use StefanAtWork\RedaktionscheckBundle\ImageText\ImageTextRepository;
use StefanAtWork\RedaktionscheckBundle\RedaktionscheckBundle;
use StefanAtWork\RedaktionscheckBundle\Scan\FindingAccess;
use StefanAtWork\RedaktionscheckBundle\Scan\Scanner;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\ResponseHeaderBag;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * The text recognition itself runs in the browser, see public/images.js.
 */
#[Route('/%contao.backend.route_prefix%/redaktionscheck/images', name: 'redaktionscheck_images', defaults: ['_scope' => 'backend', '_token_check' => true])]
final class ImageTextController extends AbstractController
{
    public function __construct(
        private readonly ImageTextRepository $imageTexts,
        private readonly FindingAccess $access,
        private readonly Scanner $scanner,
        private readonly TranslatorInterface $translator,
        private readonly UploadDirectory $uploads,
    ) {
    }

    #[Route('', name: '_pending', methods: ['GET'])]
    public function pending(): Response
    {
        // The script adds the address of the images itself
        return new JsonResponse(array_map(strval(...), array_keys($this->findPending())));
    }

    #[Route('/{hash}', name: '_file', requirements: ['hash' => '[0-9a-f]{40}'], methods: ['GET'])]
    public function image(string $hash): Response
    {
        // Images may be outside of the public folders
        $path = $this->findPending()[$hash] ?? '';
        $file = $this->uploads->resolve($path) ?? throw $this->createNotFoundException();

        // Never guess the type from the content, because the file could contain a document with scripts
        $headers = [
            'Content-Type' => ImageTextCollector::mimeType($path) ?? throw $this->createNotFoundException(),
            'X-Content-Type-Options' => 'nosniff',
            'Content-Security-Policy' => "default-src 'none'; form-action 'none'; frame-ancestors 'none'; sandbox",
        ];

        return new BinaryFileResponse($file, headers: $headers, public: false, contentDisposition: ResponseHeaderBag::DISPOSITION_ATTACHMENT);
    }

    #[Route('', name: '_save', methods: ['POST'])]
    public function save(Request $request): Response
    {
        $pending = $this->findPending();

        foreach ($request->request->all('texts') as $hash => $text) {
            if (isset($pending[$hash]) && \is_string($text)) {
                $this->imageTexts->saveText($hash, $text);
            }
        }

        if ($request->request->getBoolean('finished')) {
            $this->scanner->scan();
            $this->addFlash('redaktionscheck', $this->translator->trans('images.done', [], 'redaktionscheck'));
        }

        return new Response(status: Response::HTTP_NO_CONTENT);
    }

    /**
     * @return array<string, string>
     */
    private function findPending(): array
    {
        $this->denyAccessUnlessGranted(ContaoCorePermissions::USER_CAN_ACCESS_MODULE, RedaktionscheckBundle::MODULE);

        return $this->access->filterFiles($this->imageTexts->findPending());
    }
}
