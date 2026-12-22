<?php

declare(strict_types=1);

namespace StefanAtWork\RedaktionscheckBundle\Scan;

use Contao\CoreBundle\Security\ContaoCorePermissions;
use StefanAtWork\RedaktionscheckBundle\Content\Area;
use Symfony\Component\Security\Core\Authorization\AuthorizationCheckerInterface;

/**
 * Limits the findings to those the current user can correct.
 */
class FindingAccess
{
    public function __construct(private readonly AuthorizationCheckerInterface $authorizationChecker)
    {
    }

    /**
     * @param list<array<string, mixed>> $findings
     *
     * @return list<array<string, mixed>>
     */
    public function filter(array $findings): array
    {
        $granted = [];

        $visible = array_values(array_filter($findings, function (array $finding) use (&$granted): bool {
            $table = 'tl_page' === $finding['itemTable'] ? 'tl_page' : '';

            return $granted[$finding['area'].$table][$finding['parentId']] ??= $this->isGranted(Area::from($finding['area']), $table, (int) $finding['parentId']);
        }));

        return array_map(fn (array $finding): array => 'duplicate_page_title' === ($finding['checkId'] ?? '') ? $this->hidePages($finding) : $finding, $visible);
    }

    /**
     * The other pages with the same title may be outside of the page mounts.
     *
     * @param array<string, mixed> $finding
     *
     * @return array<string, mixed>
     */
    private function hidePages(array $finding): array
    {
        preg_match_all('/(.*?\(ID (\d+)\))(?:, |$)/s', (string) $finding['excerpt'], $matches, PREG_SET_ORDER);

        $visible = array_filter($matches, fn (array $match): bool => $this->authorizationChecker->isGranted(ContaoCorePermissions::USER_CAN_ACCESS_PAGE, (int) $match[2]));

        return [
            ...$finding,
            'excerpt' => implode(', ', array_column($visible, 1)),
            'hiddenPages' => \count($matches) - \count($visible),
        ];
    }

    /**
     * @param array<string, string> $paths
     *
     * @return array<string, string>
     */
    public function filterFiles(array $paths): array
    {
        return array_filter($paths, fn (string $path): bool => $this->authorizationChecker->isGranted(ContaoCorePermissions::USER_CAN_ACCESS_PATH, $path));
    }

    public function canEditFile(string $path): bool
    {
        return $this->authorizationChecker->isGranted(ContaoCorePermissions::USER_CAN_ACCESS_MODULE, 'files')
            && $this->authorizationChecker->isGranted(ContaoCorePermissions::USER_CAN_RENAME_FILE)
            && $this->authorizationChecker->isGranted(ContaoCorePermissions::USER_CAN_ACCESS_PATH, $path);
    }

    private function isGranted(Area $area, string $table, int $parentId): bool
    {
        $module = 'tl_page' === $table ? 'page' : $area->value;

        // The permissions of the optional bundles are written as strings
        $permission = match (true) {
            'tl_page' === $table => ContaoCorePermissions::USER_CAN_EDIT_PAGE,
            Area::Article === $area => ContaoCorePermissions::USER_CAN_EDIT_ARTICLES,
            Area::News === $area => 'contao_user.news',
            Area::Event === $area => 'contao_user.calendars',
            Area::Faq === $area => 'contao_user.faqs',
            Area::Form === $area => ContaoCorePermissions::USER_CAN_EDIT_FORM,
        };

        // The permissions of a page do not include whether the user can see it in the page tree
        if (Area::Article === $area && !$this->authorizationChecker->isGranted(ContaoCorePermissions::USER_CAN_ACCESS_PAGE, $parentId)) {
            return false;
        }

        return $this->authorizationChecker->isGranted(ContaoCorePermissions::USER_CAN_ACCESS_MODULE, $module)
            && $this->authorizationChecker->isGranted($permission, $parentId);
    }
}
