<?php

declare(strict_types=1);

namespace StefanAtWork\RedaktionscheckBundle\Controller;

use Contao\CoreBundle\Controller\Backend\AbstractBackendController;
use Contao\CoreBundle\Security\ContaoCorePermissions;
use StefanAtWork\RedaktionscheckBundle\Design\Measurement;
use StefanAtWork\RedaktionscheckBundle\Design\MeasurementRepository;
use StefanAtWork\RedaktionscheckBundle\Design\PageList;
use StefanAtWork\RedaktionscheckBundle\RedaktionscheckBundle;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\BadRequestHttpException;
use Symfony\Component\Routing\Attribute\Route;

/**
 * The measurement itself runs in the browser, see public/measure.js.
 */
#[Route('/%contao.backend.route_prefix%/redaktionscheck/measurement', name: 'redaktionscheck_measurement', defaults: ['_scope' => 'backend', '_token_check' => true])]
final class MeasurementController extends AbstractBackendController
{
    public function __construct(
        private readonly PageList $pages,
        private readonly MeasurementRepository $measurements,
    ) {
    }

    #[Route('', name: '_pages', methods: ['GET'])]
    public function pages(): Response
    {
        $this->denyAccessUnlessThemesAreGranted();

        return new JsonResponse($this->pages->select());
    }

    #[Route('', name: '_save', methods: ['POST'])]
    public function save(Request $request): Response
    {
        $this->denyAccessUnlessThemesAreGranted();

        try {
            $this->measurements->save(Measurement::fromJson($request->request->getString('result')));
        } catch (\InvalidArgumentException $exception) {
            throw new BadRequestHttpException($exception->getMessage(), $exception);
        }

        return new Response(status: Response::HTTP_NO_CONTENT);
    }

    private function denyAccessUnlessThemesAreGranted(): void
    {
        $this->denyAccessUnlessGranted(ContaoCorePermissions::USER_CAN_ACCESS_MODULE, RedaktionscheckBundle::MODULE);
        $this->denyAccessUnlessGranted(ContaoCorePermissions::USER_CAN_ACCESS_MODULE, 'themes');
    }
}
