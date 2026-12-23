<?php

declare(strict_types=1);

namespace StefanAtWork\RedaktionscheckBundle\Controller;

use Contao\Config;
use Contao\Controller;
use Contao\CoreBundle\Security\ContaoCorePermissions;
use StefanAtWork\RedaktionscheckBundle\Check\CheckRegistry;
use StefanAtWork\RedaktionscheckBundle\Check\Severity;
use StefanAtWork\RedaktionscheckBundle\Content\Area;
use StefanAtWork\RedaktionscheckBundle\Cts\CtsElementReader;
use StefanAtWork\RedaktionscheckBundle\Design\MeasurementRepository;
use StefanAtWork\RedaktionscheckBundle\EventListener\ReturnToDashboardListener;
use StefanAtWork\RedaktionscheckBundle\ImageText\ImageTextRepository;
use StefanAtWork\RedaktionscheckBundle\RedaktionscheckBundle;
use StefanAtWork\RedaktionscheckBundle\Scan\Filter;
use StefanAtWork\RedaktionscheckBundle\Scan\FindingAccess;
use StefanAtWork\RedaktionscheckBundle\Scan\FindingRepository;
use StefanAtWork\RedaktionscheckBundle\Scan\Scanner;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Contracts\Translation\TranslatorInterface;

#[Route('/%contao.backend.route_prefix%/redaktionscheck', defaults: ['_scope' => 'backend', '_token_check' => true])]
final class DashboardController extends AbstractDashboardController
{
    public const ROUTE = 'redaktionscheck_dashboard';

    private const ASSETS = ['redaktionscheck.css', 'measure.js', 'measure-page.js', 'images.js'];
    private const FINDINGS_PER_PAGE = 100;
    private const SESSION_KEY = 'redaktionscheck_query';

    public function __construct(
        private readonly FindingRepository $findings,
        private readonly FindingAccess $access,
        private readonly CheckRegistry $checks,
        private readonly Scanner $scanner,
        private readonly CtsElementReader $ctsElements,
        private readonly MeasurementRepository $measurements,
        private readonly ImageTextRepository $imageTexts,
        private readonly TranslatorInterface $translator,
        private readonly int $minFontSize,
    ) {
    }

    #[Route('', name: self::ROUTE, methods: ['GET'])]
    public function index(Request $request): Response
    {
        $this->denyAccessUnlessModuleIsGranted();

        $session = $request->getSession();

        // Remember the filter like the lists of Contao
        if ($request->query->has('reset')) {
            $session->remove(self::SESSION_KEY);
        } elseif (0 !== $request->query->count()) {
            $session->set(self::SESSION_KEY, $this->getQuery($request));
        } elseif ($query = $session->get(self::SESSION_KEY)) {
            return $this->redirectToRoute(self::ROUTE, $query);
        }

        // Some extensions do not register the names of their elements before
        $this->getContaoAdapter(Controller::class)->loadDataContainer('tl_content');
        $this->getContaoAdapter(Controller::class)->loadDataContainer('tl_form_field');

        $filter = Filter::fromRequest($request);
        $all = $this->access->filter($this->findings->findAll());
        $findings = $this->sort(array_filter($all, $filter->matches(...)));

        $pages = max(1, (int) ceil(\count($findings) / self::FINDINGS_PER_PAGE));
        $page = min($pages, max(1, $request->query->getInt('page', 1)));

        $lastRun = $this->findings->getLastRun();
        $showDesign = $this->isGranted(ContaoCorePermissions::USER_CAN_ACCESS_MODULE, 'themes');
        $visible = \array_slice($findings, ($page - 1) * self::FINDINGS_PER_PAGE, self::FINDINGS_PER_PAGE);

        return $this->render('@Redaktionscheck/dashboard.html.twig', [
            'title' => 'Redaktionscheck',
            'headline' => 'Redaktionscheck',
            'date_format' => $this->getContaoAdapter(Config::class)->get('datimFormat'),
            'assets_version' => $this->getAssetsVersion(),
            'last_run' => $lastRun,
            'summary' => $this->summarize($all),
            'checks' => $this->checks->all(),
            'areas' => Area::cases(),
            'filter' => $filter,
            'subjects' => $this->groupBySubject(
                $this->findings->markEdited($visible, $lastRun['tstamp'] ?? 0),
                [...$filter->toQuery(), ...($page > 1 ? ['page' => $page] : [])],
            ),
            'page' => $page,
            'pending_images' => \count($this->access->filterFiles($this->imageTexts->findPending())),
            // Only those who can change the design need it
            'show_design' => $showDesign,
            'measurement' => $showDesign ? $this->measurements->find() : null,
            'min_font_size' => $this->minFontSize,
            // The first and the last page and those around the current one
            'pages' => array_filter(range(1, $pages), static fn (int $number): bool => \in_array($number, [1, $pages], true) || abs($number - $page) <= 2),
        ]);
    }

    /**
     * Changes with the contents of the files, no matter how the extension has been installed.
     */
    private function getAssetsVersion(): string
    {
        $directory = \dirname(__DIR__, 2).'/public/';

        return substr(sha1(implode('', array_map(static fn (string $file): string => (string) sha1_file($directory.$file), self::ASSETS))), 0, 8);
    }

    #[Route('/scan', name: 'redaktionscheck_scan', methods: ['POST'])]
    public function scan(Request $request): Response
    {
        $this->denyAccessUnlessModuleIsGranted();

        $result = $this->scanner->scan();

        $this->addFlash('redaktionscheck', $this->translator->trans('message.scanned', ['%items%' => $result->items], 'redaktionscheck'));

        if ($result->skipped) {
            $this->addFlash('redaktionscheck_error', $this->translator->trans('message.skipped', ['%count%' => $result->skipped], 'redaktionscheck'));
        }

        // Continue with the new images right away
        $this->addFlash('redaktionscheck_images', true);

        return $this->redirectToDashboard($request);
    }

    #[Route('/confirm/{fingerprint}', name: 'redaktionscheck_confirm', requirements: ['fingerprint' => '[0-9a-f]{40}'], methods: ['POST'])]
    public function confirm(Request $request, string $fingerprint): Response
    {
        $this->denyAccessUnlessModuleIsGranted();

        // Only allow to confirm what the user can see
        $finding = array_values(array_filter(
            $this->access->filter($this->findings->findAll()),
            static fn (array $finding): bool => $fingerprint === $finding['fingerprint'],
        ))[0] ?? throw $this->createNotFoundException();

        if (!$this->checks->get($finding['checkId'])?->isConfirmable()) {
            throw $this->createAccessDeniedException('This finding cannot be confirmed.');
        }

        if (null === $finding['confirmedAt']) {
            $this->findings->confirm($fingerprint, $this->getUser()?->getUserIdentifier() ?? '');
            $message = 'message.confirmed';
        } else {
            $this->findings->reopen($fingerprint);
            $message = 'message.reopened';
        }

        $this->addFlash('redaktionscheck', $this->translator->trans($message, [], 'redaktionscheck'));

        return $this->redirectToDashboard($request);
    }

    /**
     * Sorts the pages with the most errors to the top and the errors of each page first.
     *
     * @param array<array<string, mixed>> $findings
     *
     * @return list<array<string, mixed>>
     */
    private function sort(array $findings): array
    {
        $errors = [];
        $total = [];

        foreach ($findings as $finding) {
            $key = $this->subjectKey($finding);
            $errors[$key] = ($errors[$key] ?? 0) + (int) (Severity::Error->value === $finding['severity']);
            $total[$key] = ($total[$key] ?? 0) + 1;
        }

        usort($findings, function (array $a, array $b) use ($errors, $total): int {
            $keyA = $this->subjectKey($a);
            $keyB = $this->subjectKey($b);

            return [$errors[$keyB], $total[$keyB], $keyA, $a['severity'], $a['id']] <=> [$errors[$keyA], $total[$keyA], $keyB, $b['severity'], $b['id']];
        });

        return $findings;
    }

    /**
     * @param list<array<string, mixed>> $findings
     * @param array<string, int|string>  $query    The current list, to return to it
     *
     * @return array<string, array<string, mixed>>
     */
    private function groupBySubject(array $findings, array $query): array
    {
        $subjects = [];

        foreach ($findings as $finding) {
            $key = $this->subjectKey($finding);

            $subjects[$key] ??= [
                'key' => $key,
                'area' => $finding['area'],
                'title' => $finding['subjectTitle'],
                'context' => $finding['context'],
                'findings' => [],
            ];

            $origin = [ReturnToDashboardListener::PARAMETER => http_build_query([...$query, 'subject' => $key])];

            $finding['check'] = $this->checks->get($finding['checkId']);
            $finding['editUrl'] = $this->generateUrl('contao_backend', [
                'do' => 'tl_page' === $finding['itemTable'] ? 'page' : $finding['area'],
                'table' => $finding['itemTable'],
                'id' => $finding['itemId'],
                'act' => 'edit',
                ...$origin,
            ]);
            // The element has no field that could solve the problem
            $finding['fileOnly'] = $finding['file'] && ('gallery' === $finding['itemType'] || $this->ctsElements->needsFileMetadata($finding['itemType']));
            $finding['fileUrl'] = $finding['file'] && $this->access->canEditFile($finding['file'])
                ? $this->generateUrl('contao_backend', ['do' => 'files', 'act' => 'edit', 'id' => $finding['file'], ...$origin])
                : null;

            $subjects[$key]['findings'][] = $finding;
        }

        return $subjects;
    }

    private function subjectKey(array $finding): string
    {
        return $finding['area'].'-'.$finding['subjectId'];
    }

    /**
     * @param list<array<string, mixed>> $findings
     *
     * @return array{error: int, review: int, confirmed: int, subjects: int, checks: array<string, int>}
     */
    private function summarize(array $findings): array
    {
        $summary = ['error' => 0, 'review' => 0, 'confirmed' => 0];
        $checks = [];
        $subjects = [];

        foreach ($findings as $finding) {
            if (null !== $finding['confirmedAt']) {
                ++$summary['confirmed'];

                continue;
            }

            ++$summary[$finding['severity']];
            $checks[$finding['checkId']] = ($checks[$finding['checkId']] ?? 0) + 1;
            $subjects[$this->subjectKey($finding)] = true;
        }

        arsort($checks);

        return [...$summary, 'subjects' => \count($subjects), 'checks' => $checks];
    }

    private function denyAccessUnlessModuleIsGranted(): void
    {
        $this->denyAccessUnlessGranted(ContaoCorePermissions::USER_CAN_ACCESS_MODULE, RedaktionscheckBundle::MODULE);
    }

    private function redirectToDashboard(Request $request): RedirectResponse
    {
        return $this->redirectToRoute(self::ROUTE, $this->getQuery($request), Response::HTTP_SEE_OTHER);
    }

    /**
     * @return array<string, int|string>
     */
    private function getQuery(Request $request): array
    {
        $query = Filter::fromRequest($request)->toQuery();

        if (($page = $request->query->getInt('page')) > 1) {
            $query['page'] = $page;
        }

        return $query;
    }
}
