<?php

declare(strict_types=1);

namespace StefanAtWork\RedaktionscheckBundle\Scan;

use Contao\CoreBundle\Security\ContaoCorePermissions;
use StefanAtWork\RedaktionscheckBundle\Check\DuplicatePageTitleCheck;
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
        $files = [];

        $visible = array_filter($findings, function (array $finding) use (&$granted, &$files): bool {
            // Findings of older versions do not say which files and pages they describe
            if (!isset($finding['sourceFiles'], $finding['relatedPages'])) {
                return false;
            }

            $table = 'tl_page' === $finding['itemTable'] ? 'tl_page' : '';

            if (!$granted[$finding['area'].$table][$finding['parentId']] ??= $this->isGranted(Area::from($finding['area']), $table, (int) $finding['parentId'])) {
                return false;
            }

            // A finding must not reveal anything about files the user cannot see
            foreach ($this->decode($finding['sourceFiles']) as $path) {
                if (!$files[$path] ??= $this->authorizationChecker->isGranted(ContaoCorePermissions::USER_CAN_ACCESS_PATH, $path)) {
                    return false;
                }
            }

            return true;
        });

        return array_values(array_map($this->describePages(...), $visible));
    }

    /**
     * The other pages with the same title may be outside of the page mounts.
     *
     * @param array<string, mixed> $finding
     *
     * @return array<string, mixed>
     */
    private function describePages(array $finding): array
    {
        if (!$pages = $this->decode($finding['relatedPages'])) {
            return $finding;
        }

        $visible = array_filter($pages, fn (int $id): bool => $this->authorizationChecker->isGranted(ContaoCorePermissions::USER_CAN_ACCESS_PAGE, $id), ARRAY_FILTER_USE_KEY);

        return [
            ...$finding,
            'excerpt' => DuplicatePageTitleCheck::describe($visible),
            'hiddenPages' => \count($pages) - \count($visible),
        ];
    }

    /**
     * @return array<int, string>
     */
    private function decode(string $json): array
    {
        return json_decode($json, true, flags: JSON_THROW_ON_ERROR);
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
